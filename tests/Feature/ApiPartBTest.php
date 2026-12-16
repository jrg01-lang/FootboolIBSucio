<?php

// [SISTEMA]

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Event;
use App\Models\Image;
use App\Models\MatchDay;
use App\Models\Role;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiPartBTest extends TestCase
{
    use DatabaseTransactions;

    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'footballIB',
            'database.connections.mysql.username' => 'footballIB',
            'database.connections.mysql.password' => '',
        ]);
    }

    public function test_unauthenticated_requests_are_rejected_with_401(): void
    {
        $this->getJson('/api/user')->assertStatus(401);
        $this->getJson('/api/event')->assertStatus(401);
        $this->getJson('/api/standing')->assertStatus(401);
        $this->postJson('/api/logout')->assertStatus(401);
    }

    public function test_register_creates_visitant_user_with_uppercase_names_and_lowercase_email(): void
    {
        $payload = [
            'firstname' => 'prova',
            'lastname' => 'prova',
            'email' => 'PROVA.Test@ABC.com',
            'dni' => '43044380H',
            'phone' => '600000001',
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ];

        $response = $this->postJson('/api/register', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('user.email', 'prova.test@abc.com')
            ->assertJsonPath('user.role', 'visitant')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure([
                'access_token',
                'token_type',
                'user' => ['identificador', 'nom', 'llinatge', 'dni', 'email', 'phone', 'status', 'role'],
            ]);

        $rawRow = DB::table('users')->where('email', 'prova.test@abc.com')->first();
        $this->assertNotNull($rawRow);
        $this->assertSame('PROVA', $rawRow->first_name);
        $this->assertSame('PROVA', $rawRow->last_name);
        $this->assertSame('prova.test@abc.com', $rawRow->email);
    }

    public function test_login_and_logout_revoke_sanctum_token(): void
    {
        $this->postJson('/api/login', [
            'email' => 'marbonas@balearfootball.com',
            'password' => 'wrong-password',
        ])->assertStatus(401);

        $loginResponse = $this->postJson('/api/login', [
            'email' => 'marbonas@balearfootball.com',
            'password' => '12345678',
        ]);

        $loginResponse->assertStatus(200)
            ->assertJsonPath('user.email', 'marbonas@balearfootball.com')
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('status', 'Login OK successful');

        $token = $loginResponse->json('access_token');
        $this->assertNotEmpty($token);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/event')
            ->assertStatus(200);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/logout')
            ->assertStatus(200)
            ->assertJsonPath('message', 'Logout OK successful');

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/event')
            ->assertStatus(401);
    }

    public function test_multi_auth_middleware_accepts_api_key_and_rejects_invalid_key(): void
    {
        $validKey = 'p7J4H1G2kLzT9fDxXy3mK8Qc6nA0Wr5vBLpYv7R';

        $this->withHeader('x-api-key', 'invalid-key')
            ->getJson('/api/event')
            ->assertStatus(401);

        $this->withHeader('x-api-key', $validKey)
            ->getJson('/api/event')
            ->assertStatus(200)
            ->assertJsonPath('meta', 'Events mostrats correctament');

        $this->withHeader('x-api-key', $validKey)
            ->getJson('/api/user')
            ->assertStatus(200)
            ->assertJsonPath('meta', 'Usuaris mostrats correctament');

        $this->withHeader('x-api-key', $validKey)
            ->getJson('/api/event/99999')
            ->assertStatus(404)
            ->assertJsonPath('message', 'No hem trobat elements.');
    }

    public function test_users_crud_roles_binding_and_cascading_destroy(): void
    {
        $visitantRoleId = Role::where('name', 'visitant')->value('id');
        $adminRoleId = Role::where('name', 'admin')->value('id');

        $visitant = User::where('role_id', $visitantRoleId)->firstOrFail();
        $admin = User::where('role_id', $adminRoleId)->firstOrFail();

        $visitantToken = $visitant->createToken('test-visitant')->plainTextToken;
        $adminToken = $admin->createToken('test-admin')->plainTextToken;

        // Visitant CAN view show by ID or email
        $this->withHeader('Authorization', 'Bearer '.$visitantToken)
            ->getJson('/api/user/'.$visitant->id)
            ->assertStatus(200)
            ->assertJsonPath('data.identificador', $visitant->id)
            ->assertJsonPath('meta', 'Usuari mostrat correctament')
            ->assertJsonStructure([
                'data' => ['identificador', 'nom', 'llinatge', 'dni', 'email', 'phone', 'status', 'role', 'comments'],
                'meta',
            ]);

        $this->app['auth']->forgetGuards();

        // Visitant CANNOT access index, update, or destroy (403)
        $this->withHeader('Authorization', 'Bearer '.$visitantToken)
            ->getJson('/api/user')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer '.$visitantToken)
            ->putJson('/api/user/'.$visitant->email, ['name' => 'Test'])
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer '.$visitantToken)
            ->deleteJson('/api/user/'.$visitant->email)
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();

        // Admin CAN update by email using PDF payload aliases ("name", "lastname")
        $targetUser = User::create([
            'first_name' => 'Target',
            'last_name' => 'User',
            'dni' => '99887766Z',
            'email' => 'target.delete@abc.com',
            'phone' => '611223344',
            'password' => '12345678',
            'role_id' => $visitantRoleId,
        ]);

        $event = Event::firstOrFail();
        $comment = new Comment;
        $comment->comment = 'Comentari de prova per esborrar';
        $comment->score = 5;
        $comment->status = 'y';
        $comment->user_id = $targetUser->id;
        $comment->event_id = $event->id;
        $comment->save();

        $image = new Image;
        $image->url = 'https://via.placeholder.com/640x480.png';
        $image->comment_id = $comment->id;
        $image->save();

        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->putJson('/api/user/'.$targetUser->email, [
                'name' => 'prova',
                'lastname' => 'prova',
                'dni' => '99887766Z',
                'phone' => '600000001',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.nom', 'PROVA')
            ->assertJsonPath('data.phone', '600000001');

        // Admin CAN destroy by email with full referential integrity cleanup
        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->deleteJson('/api/user/'.urlencode($targetUser->email))
            ->assertStatus(200);

        $this->assertDatabaseMissing('users', ['id' => $targetUser->id]);
        $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
        $this->assertDatabaseMissing('images', ['id' => $image->id]);
    }

    public function test_events_index_show_filtering_and_store(): void
    {
        $apiKey = 'p7J4H1G2kLzT9fDxXy3mK8Qc6nA0Wr5vBLpYv7R';

        $this->withHeader('x-api-key', $apiKey)
            ->getJson('/api/event')
            ->assertStatus(200)
            ->assertJsonPath('meta', 'Events mostrats correctament')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'partit', 'resultat', 'data', 'hora', 'mitjana', 'comments'],
                ],
                'meta',
            ]);

        // Filter by team name (home + away) via show, /find/{value}, and ?name=
        $team = Team::where('name', 'Pasto de Grama')->firstOrFail();
        $expectedAllCount = Event::where('team_id_home', $team->id)
            ->orWhere('team_id_away', $team->id)
            ->count();
        $expectedHomeCount = Event::where('team_id_home', $team->id)->count();

        $allResponse = $this->withHeader('x-api-key', $apiKey)
            ->getJson('/api/event/'.rawurlencode('Pasto de Grama'))
            ->assertStatus(200);
        $this->assertCount($expectedAllCount, $allResponse->json('data'));

        $findResponse = $this->withHeader('x-api-key', $apiKey)
            ->getJson('/api/event/find/'.rawurlencode('Pasto de Grama'))
            ->assertStatus(200);
        $this->assertCount($expectedAllCount, $findResponse->json('data'));

        $queryResponse = $this->withHeader('x-api-key', $apiKey)
            ->getJson('/api/event?name='.rawurlencode('Pasto de Grama'))
            ->assertStatus(200);
        $this->assertCount($expectedAllCount, $queryResponse->json('data'));

        // Filter by team home only via separated search route
        $homeResponse = $this->withHeader('x-api-key', $apiKey)
            ->getJson('/api/event/home/'.rawurlencode('Pasto de Grama'))
            ->assertStatus(200);
        $this->assertCount($expectedHomeCount, $homeResponse->json('data'));

        // Single event by ID
        $this->withHeader('x-api-key', $apiKey)
            ->getJson('/api/event/5')
            ->assertStatus(200)
            ->assertJsonPath('data.id', 5);

        // Store matchday with 5 events (exact PDF page 4 payload)
        $storePayload = [
            'reference' => '2026-01-16',
            'events' => [
                [
                    'day' => '2026-01-16',
                    'hour' => '12:00',
                    'goals_home' => 2,
                    'goals_away' => 1,
                    'team_name_home' => 'Aston Birra',
                    'team_name_away' => 'Marratxí United',
                    'referee' => 87,
                ],
                [
                    'day' => '2026-01-16',
                    'hour' => '16:00',
                    'goals_home' => 1,
                    'goals_away' => 2,
                    'team_name_home' => 'Atlético Despiste',
                    'team_name_away' => 'Nottingham Miedo',
                    'referee' => 83,
                ],
                [
                    'day' => '2026-01-16',
                    'hour' => '18:00',
                    'goals_home' => 3,
                    'goals_away' => 1,
                    'team_name_home' => 'Pasto de Grama',
                    'team_name_away' => 'Pichichis de Sofá',
                    'referee' => 27,
                ],
                [
                    'day' => '2026-01-17',
                    'hour' => '20:00',
                    'goals_home' => 2,
                    'goals_away' => 2,
                    'team_name_home' => 'Real Suciedad',
                    'team_name_away' => 'Vodka Juniors',
                    'referee' => 81,
                ],
                [
                    'day' => '2026-01-17',
                    'hour' => '21:30',
                    'goals_home' => 0,
                    'goals_away' => 1,
                    'team_name_home' => 'Yayo Vallecano',
                    'team_name_away' => 'Árbitro Penalty',
                    'referee' => 34,
                ],
            ],
        ];

        $storeResponse = $this->withHeader('x-api-key', $apiKey)
            ->postJson('/api/event', $storePayload);

        $storeResponse->assertStatus(201)
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta', 'Jornada i events creats correctament');

        $matchday = MatchDay::where('day_of_reference', '2026-01-16')->first();
        $this->assertNotNull($matchday);

        $firstCreatedId = $storeResponse->json('data.0.id');
        $createdEvent = Event::with(['referees', 'players'])->findOrFail($firstCreatedId);
        $this->assertCount(1, $createdEvent->referees);
        $this->assertSame(87, $createdEvent->referees->first()->shirt_number);
        $this->assertGreaterThan(0, $createdEvent->players->count());
    }

    public function test_standing_endpoint_returns_ordered_league_table(): void
    {
        $apiKey = 'p7J4H1G2kLzT9fDxXy3mK8Qc6nA0Wr5vBLpYv7R';

        $response = $this->withHeader('x-api-key', $apiKey)
            ->getJson('/api/standing');

        $response->assertStatus(200)
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta', 'Classificació mostrada correctament')
            ->assertJsonPath('data.0.nom', 'Nottingham Miedo')
            ->assertJsonPath('data.0.punts', 19)
            ->assertJsonPath('data.0.diferencia_de_gols', 6)
            ->assertJsonPath('data.0.gols_a_favor', 17)
            ->assertJsonPath('data.0.gols_en_contra', 11)
            ->assertJsonPath('data.1.nom', 'Árbitro Penalty')
            ->assertJsonPath('data.1.punts', 16)
            ->assertJsonPath('data.2.nom', 'Pasto de Grama')
            ->assertJsonPath('data.2.punts', 16)
            ->assertJsonPath('data.9.nom', 'Vodka Juniors')
            ->assertJsonPath('data.9.punts', 7);
    }
}

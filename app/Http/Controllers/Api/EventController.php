<?php

// [SISTEMA]

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEventRequest;
use App\Http\Resources\EventResource;
use App\Http\Resources\LeagueStandingResource;
use App\Models\Event;
use App\Models\LeagueStanding;
use App\Models\MatchDay;
use App\Models\Player;
use App\Models\Referee;
use App\Models\Team;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class EventController extends Controller
{
    /**
     * Display a listing of events, optionally filtered via compact ->when() clauses.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $teamFilter = $request->query('name') ?? $request->query('team');

        $events = Event::with([
            'homeTeam',
            'awayTeam',
            'comments' => fn ($query) => $query->orderByDesc('created_at'),
            'comments.images',
        ])
            ->when($request->query('home'), function ($query, string $home): void {
                $team = $this->resolveTeam($home);
                $query->where('team_id_home', $team->id);
            })
            ->when($teamFilter, function ($query, string $teamValue): void {
                $team = $this->resolveTeam($teamValue);
                $query->where(function ($subQuery) use ($team): void {
                    $subQuery->where('team_id_home', $team->id)
                        ->orWhere('team_id_away', $team->id);
                });
            })
            ->orderBy('id')
            ->get();

        return EventResource::collection($events)->additional([
            'meta' => 'Events mostrats correctament',
        ]);
    }

    /**
     * Grouped search endpoint (Slide 48): find an event by ID or all matches for a team name.
     */
    public function find(string $value): EventResource|AnonymousResourceCollection
    {
        return $this->show($value);
    }

    /**
     * Display an event by numeric ID or all home and away events for a team name.
     */
    public function show(string $value): EventResource|AnonymousResourceCollection
    {
        $decoded = urldecode($value);

        if (is_numeric($decoded)) {
            return $this->showById((int) $decoded);
        }

        return $this->showByTeam($decoded);
    }

    /**
     * Display a single event by its ID.
     */
    public function showById(int $id): EventResource
    {
        $event = Event::with([
            'homeTeam',
            'awayTeam',
            'comments' => fn ($query) => $query->orderByDesc('created_at'),
            'comments.images',
        ])->findOrFail($id);

        return (new EventResource($event))->additional([
            'meta' => 'Event mostrat correctament',
        ]);
    }

    /**
     * Display only home events for a given team (by ID or name).
     */
    public function showByTeamHome(string $team): AnonymousResourceCollection
    {
        $teamModel = $this->resolveTeam($team);

        $events = Event::with([
            'homeTeam',
            'awayTeam',
            'comments' => fn ($query) => $query->orderByDesc('created_at'),
            'comments.images',
        ])
            ->where('team_id_home', $teamModel->id)
            ->orderBy('id')
            ->get();

        return EventResource::collection($events)->additional([
            'meta' => 'Events mostrats correctament',
        ]);
    }

    /**
     * Display both home and away events for a given team (by ID or name).
     */
    public function showByTeam(string $team): AnonymousResourceCollection
    {
        $teamModel = $this->resolveTeam($team);

        $events = Event::with([
            'homeTeam',
            'awayTeam',
            'comments' => fn ($query) => $query->orderByDesc('created_at'),
            'comments.images',
        ])
            ->where(function ($query) use ($teamModel): void {
                $query->where('team_id_home', $teamModel->id)
                    ->orWhere('team_id_away', $teamModel->id);
            })
            ->orderBy('id')
            ->get();

        return EventResource::collection($events)->additional([
            'meta' => 'Events mostrats correctament',
        ]);
    }

    /**
     * Store a matchday along with its events, referees, and all players from both teams.
     */
    public function store(StoreEventRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $createdEvents = DB::transaction(function () use ($validated): array {
            $matchday = MatchDay::firstOrCreate([
                'day_of_reference' => $validated['reference'],
            ]);

            $teams = Team::whereIn(
                'name',
                collect($validated['events'])
                    ->flatMap(fn (array $item) => [$item['team_name_home'], $item['team_name_away']])
                    ->unique()
                    ->values()
            )->get()->keyBy('name');

            $events = [];

            foreach ($validated['events'] as $index => $item) {
                $teamHome = $teams->get($item['team_name_home']);
                $teamAway = $teams->get($item['team_name_away']);

                $exists = Event::where('matchday_id', $matchday->id)
                    ->where('team_id_home', $teamHome->id)
                    ->where('team_id_away', $teamAway->id)
                    ->exists();

                if ($exists) {
                    throw ValidationException::withMessages([
                        "events.{$index}" => [
                            "El partit {$teamHome->name} vs {$teamAway->name} ja existeix a la jornada {$matchday->day_of_reference}.",
                        ],
                    ]);
                }

                $event = Event::create([
                    'matchday_id' => $matchday->id,
                    'day' => $item['day'],
                    'hour' => $item['hour'],
                    'team_id_home' => $teamHome->id,
                    'team_id_away' => $teamAway->id,
                    'goals_home' => $item['goals_home'],
                    'goals_away' => $item['goals_away'],
                ]);

                $shirtNumbers = is_array($item['referee']) ? $item['referee'] : [$item['referee']];
                $refereeIds = Referee::whereIn('shirt_number', array_map('intval', $shirtNumbers))->pluck('id');
                $event->referees()->syncWithoutDetaching($refereeIds);

                $playerIds = Player::whereIn('team_id', [$teamHome->id, $teamAway->id])->pluck('id');
                $event->players()->syncWithoutDetaching($playerIds);

                $event->load(['homeTeam', 'awayTeam', 'comments.images']);
                $events[] = $event;
            }

            return $events;
        });

        return EventResource::collection(collect($createdEvents))
            ->additional(['meta' => 'Jornada i events creats correctament'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Build a temporary league_standings table from all events and return the ordered tournament standings.
     */
    public function standings(): AnonymousResourceCollection
    {
        DB::statement('DROP TEMPORARY TABLE IF EXISTS league_standings');

        Schema::create('league_standings', function (Blueprint $table): void {
            $table->temporary();
            $table->id();
            $table->unsignedBigInteger('team_id')->unique();
            $table->integer('points')->default(0);
            $table->integer('goalsScored')->default(0);
            $table->integer('goalsAgainst')->default(0);
            $table->timestamps();
        });

        $standingsMap = [];

        foreach (Team::all() as $team) {
            $standingsMap[$team->id] = LeagueStanding::create([
                'team_id' => $team->id,
                'points' => 0,
                'goalsScored' => 0,
                'goalsAgainst' => 0,
            ]);
        }

        foreach (Event::all() as $event) {
            $homeStanding = $standingsMap[$event->team_id_home] ?? null;
            $awayStanding = $standingsMap[$event->team_id_away] ?? null;

            if (! $homeStanding || ! $awayStanding) {
                continue;
            }

            $goalsHome = (int) $event->goals_home;
            $goalsAway = (int) $event->goals_away;

            $homePoints = 0;
            $awayPoints = 0;

            if ($goalsHome > $goalsAway) {
                $homePoints = 3;
            } elseif ($goalsHome < $goalsAway) {
                $awayPoints = 3;
            } else {
                $homePoints = 1;
                $awayPoints = 1;
            }

            $homeStanding->points += $homePoints;
            $homeStanding->goalsScored += $goalsHome;
            $homeStanding->goalsAgainst += $goalsAway;
            $homeStanding->save();

            $awayStanding->points += $awayPoints;
            $awayStanding->goalsScored += $goalsAway;
            $awayStanding->goalsAgainst += $goalsHome;
            $awayStanding->save();
        }

        $standings = LeagueStanding::with('team')
            ->orderByDesc('points')
            ->orderByRaw('(goalsScored - goalsAgainst) DESC')
            ->orderByDesc('goalsScored')
            ->orderBy('goalsAgainst', 'asc')
            ->get();

        return LeagueStandingResource::collection($standings)->additional([
            'meta' => 'Classificació mostrada correctament',
        ]);
    }

    /**
     * Resolve a Team model by numeric ID or decoded team name.
     */
    private function resolveTeam(string $value): Team
    {
        $decoded = urldecode($value);

        if (is_numeric($decoded)) {
            return Team::findOrFail((int) $decoded);
        }

        return Team::where('name', $decoded)->firstOrFail();
    }
}

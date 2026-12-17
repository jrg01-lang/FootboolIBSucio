# Documentación Técnica — Parte B (API REST de FootballIB siguiendo la Guía UD4)

Este documento describe **todo lo implementado para completar la Parte B del proyecto FootballIB** (incluidos los **dos retos voluntarios**) siguiendo **estrictamente la presentación UD4 – Creació d'API REST del profesor Bartomeu Vives**, y explica **por qué** se ha tomado cada decisión en cada archivo.

---

## 1. Instalación del Sistema API (Sanctum + Laravel Breeze)

Siguiendo las diapositivas **13–14 y 56–57** de la UD4:
1. Se instaló **Laravel Sanctum** (`composer require laravel/sanctum`, equivalente a `php artisan install:api`), publicando `config/sanctum.php` y la migración `personal_access_tokens`.
2. Se instaló **Laravel Breeze** (`composer require laravel/breeze --dev`) y se ejecutó `php artisan breeze:install api`, generando la estructura base de autenticación de Breeze en `app/Http/Controllers/Auth/`.
3. En `app/Models/User.php` se añadió el trait `Laravel\Sanctum\HasApiTokens` (diapositiva 14) para permitir `createToken('auth_token')->plainTextToken` y `currentAccessToken()->delete()`.

### Por qué se ajustó `bootstrap/app.php` tras `breeze:install api`
- `breeze:install api` añade `EnsureFrontendRequestsAreStateful` en el grupo `api` para apps SPA con cookies. Sin embargo, el enunciado exige usar `APP_KEY=p7J4H1G2kLzT9fDxXy3mK8Qc6nA0Wr5vBLpYv7R` (**39 caracteres**, no una clave `base64:` de 32 bytes para `AES-256-CBC`), por lo que el cifrado de cookies fallaría.
- Al configurar `bootstrap/app.php` siguiendo las **diapositivas 72, 73, 79 y 81** (sin `EnsureFrontendRequestsAreStateful`, con `throttle:api`, alias de middlewares y `withExceptions`), las rutas API funcionan **100% *stateless*** (principio REST de la diapositiva 6) mediante Bearer tokens de Sanctum o API-Key.

---

## 2. Estructura de Carpetas y Convenciones UD4

Siguiendo las diapositivas **15–17 y 21**:
- **Rutas API**: `routes/api.php` (separadas de `routes/web.php`).
- **Controladores CRUD API**: ubicados dentro de **`app/Http/Controllers/Api/`** (diapositiva 21: `Api/UserController`, `Api/EventController`), separados de los web y de `Auth/`.
- **Controladores de Autenticación Breeze**: `app/Http/Controllers/Auth/RegisteredUserController.php` y `app/Http/Controllers/Auth/AuthenticatedSessionController.php` (diapositiva 58).
- **Resources**: `app/Http/Resources/` (`UserResource`, `EventResource`, `CommentResource`, `ImageResource`, `LeagueStandingResource`).
- **Requests**: `app/Http/Requests/` (`UpdateUserRequest`, `DestroyUserRequest`, `StoreEventRequest`).
- **Middlewares**: `app/Http/Middleware/` (`ApiKeyMiddleware`, `MultiAuthMiddleware`, `CheckRoleAdminMiddleware`, `CheckRoleMiddleware`).
- **Bootstrap y Providers**: `bootstrap/app.php` y `app/Providers/AppServiceProvider.php`.

---

## 3. Respeto Intacto a la Parte A

- Se ha conservado la **Parte A exactamente igual** que en el proyecto original (`models`, `migrations`, `seeders` y `factories` sin alterar).
- El único añadido sobre `app/Models/User.php` es activar el trait `Laravel\Sanctum\HasApiTokens` (diapositiva 14 y comentario `// AFEGIR IMPORTANT !!!!!` del propio archivo original); el método `isAdmin()` ya venía incluido en dicho modelo.
- Para no tocar los modelos/mutadores de la Parte A, la conversión a **MAYÚSCULAS** de `first_name` / `last_name`, la normalización a **minúsculas** de `email` y la ordenación descendente de `comments` (`orderByDesc('created_at')`) se aplican directamente desde la capa de la Parte B (`RegisteredUserController`, `UpdateUserRequest`, `Api\UserController` y `Api\EventController`).

---

## 4. Autenticación Breeze + Sanctum (`Auth/`)

### 4.1. `RegisteredUserController@store` (`POST /api/register` — Diapositivas 59–61 y 65)
- Normaliza `"firstname"`/`"name"` y `"lastname"` para aceptar tanto el JSON del PDF del proyecto (`firstname`/`lastname`) como el de la diapositiva 65 (`name`/`lastname`).
- Valida con mensajes personalizados en catalán dentro de `try { ... } catch (ValidationException $e) { ... } catch (Exception $e) { ... }`.
- Crea el usuario con `Hash::make($validated['password'])` y rol `'visitant'` por defecto, dispara `event(new Registered($user))`, genera el token `$user->createToken('auth_token')->plainTextToken` y devuelve HTTP `201` con `access_token`, `token_type: "Bearer"` y `user` (`UserResource`).

### 4.2. `AuthenticatedSessionController` (`POST /api/login`, `POST|DELETE /api/logout` — Diapositivas 62–64 y 66–67)
- **`store()` (login)**:
  - Valida `email` y `password` con los mensajes en catalán de la diapositiva 62.
  - Intenta autenticar con `Auth::attempt($credentials)` (diapositiva 63); si falla devuelve `401` con `'Credencials d\'accés invàlides'`.
  - Recupera al usuario mediante `Auth::guard('sanctum')->user()` (diapositiva 63), crea su token Sanctum y limpia la sesión temporal del guard `web` (`Auth::guard('web')->logout()`) para mantener el API estrictamente *stateless* (diapositiva 6) y que las peticiones posteriores usen el Bearer token real en lugar de un `TransientToken` de sesión.
  - Devuelve `200` con `access_token`, `token_type: "Bearer"`, `user` (`UserResource`) y `'status' => 'Login OK successful'`.
- **`destroy()` (logout)**:
  - Obtiene `$user = Auth::guard('sanctum')->user()` (diapositiva 64), borra su token actual (`$token->delete()`) y devuelve `['message' => 'Logout OK successful']`.

---

## 5. Middlewares, Rate Limiting y Excepciones JSON

### 5.1. `ApiKeyMiddleware` (Diapositiva 71 — Alias `'API-KEY'`)
- Lee la cabecera `x-api-key` y la compara de forma segura con `hash_equals()` frente a `APP_KEY` (`p7J4H1G2kLzT9fDxXy3mK8Qc6nA0Wr5vBLpYv7R`). Si falla devuelve `['Error' => 'Clau invàlida']` con HTTP `401`.

### 5.2. `MultiAuthMiddleware` (Diapositiva 82 — Alias `'MULTI-AUTH'` / Reto Voluntario +1p)
- **Por qué existe**: aplicar a la vez `auth:sanctum` y `API-KEY` crea una condición **AND** incompatible. `MultiAuthMiddleware` implementa una condición **OR**:
  1. Comprueba `Auth::guard('sanctum')->check()`. Si hay un token Sanctum válido, asigna el usuario y deja pasar.
  2. Si no, comprueba la cabecera `x-api-key` con `hash_equals()`. Si es válida, marca `auth_via_api_key = true` y deja pasar.
  3. Si fallan ambos, devuelve `401` (`'No autenticat'`).

### 5.3. `CheckRoleAdminMiddleware` y `CheckRoleMiddleware` (Diapositivas 76–80)
- `CheckRoleAdminMiddleware` (`CHECK-ROLEADMIN`): si la petición no viene por API-Key, comprueba `Auth::guard('sanctum')->check()` (`401`) y `Auth::guard('sanctum')->user()->isAdmin()` (`403` `'Accés denegat: permisos insuficients'`). Protege `index`, `update` y `destroy` de usuarios (diapositiva 80).
- `CheckRoleMiddleware` (`CheckRoleMiddleware:admin,visitant`): protege `show` de usuarios.

### 5.4. Rate Limiting y Patrones en `AppServiceProvider` + `withExceptions` (Diapositivas 73 y 81)
- En `app/Providers/AppServiceProvider.php`: se define `RateLimiter::for('api', ...)` (60 peticiones/minuto) y `Route::pattern('id', '[0-9]+')`.
- En `bootstrap/app.php`: se activa `$middleware->api('throttle:api')` y se configuran los manejadores JSON de excepciones para `api/*` (diapositiva 73): `404` (`'No hem trobat elements.'`), `401` (`'No estàs autenticat.'`), `422` (errores de validación) y `500`/HTTP genérico.

---

## 6. Filtrado, Route Model Binding y CRUDs (`Api\UserController` y `Api\EventController`)

### 6.1. `Route::bind('user', ...)` en `routes/api.php` (Diapositiva 46)
- Se definió `Route::bind('user', ...)` directamente en `routes/api.php` tal como enseña la diapositiva 46:
  ```php
  Route::bind('user', function (string $value) {
      return is_numeric($value)
          ? User::findOrFail($value)
          : User::where('email', mb_strtolower(urldecode($value), 'UTF-8'))->firstOrFail();
  });
  ```
- De este modo `show`, `update` y `destroy` aceptan tanto un `ID` numérico como un `email` sin duplicar lógica en el controlador.

### 6.2. `Api\UserController` (`UpdateUserRequest`, `DestroyUserRequest`, `UserResource`)
- **`index`**: carga `User::with('role')` y omite `comments` gracias a `whenLoaded` en `UserResource`.
- **`show`**: carga `role`, `comments.event.homeTeam`, `comments.event.awayTeam` y `comments.images` sin recursión infinita.
- **`update`**: validado por `UpdateUserRequest` (normaliza `"name"`/`"lastname"` del PDF y usa `Rule::unique()->ignore($userId)`).
- **`destroy`**: validado por `DestroyUserRequest`; dentro de `DB::transaction()` elimina en orden `images` -> `comments` (disparando los triggers MySQL de recálculo de puntuaciones en `events` y `matchdays`) -> `tokens`/`sessions` -> `user`, cumpliendo la integridad referencial `ON DELETE RESTRICT` (+1p completo).

### 6.3. `Api\EventController` (`StoreEventRequest`, `EventResource`, `CommentResource`, `ImageResource`)
- **`index`** (Diapositivas 26 y 51): filtrado compacto con `->when(...)` por `?name=`, `?team=` y `?home=`.
- **Rutas agrupadas y separadas** (Diapositivas 48–49):
  - `GET /api/event/find/{value}` -> `find()` (por ID o por nombre de equipo).
  - `GET /api/event/id/{id}` -> `showById()`.
  - `GET /api/event/home/{team}` -> `showByTeamHome()` (solo partidos como local).
  - `GET /api/event/team/{team}` -> `showByTeam()` (partidos como local y visitante).
  - `GET /api/event/{event}` -> `show()` (ID o nombre de equipo).
- **`EventResource`**: calcula `"mitjana"` (`totalScore / countScore`) y sobreescribe `toResponse()` para preservar la clave externa `"data"` cuando un único evento incluye el campo catalán `"data"` (fecha).
- **`store`** (`POST /api/event`): crea dentro de `DB::transaction()` la jornada (`MatchDay::firstOrCreate`), los partidos (`Event`), asocia el árbitro en `event_referee` por su dorsal (`shirt_number`) e inscribe automáticamente a todos los jugadores de ambos equipos en `event_player`.

---

## 7. Reto Voluntario (+2p): Clasificación (`GET /api/standing`)

- Implementado en `Api\EventController::standings()` con el modelo `App\Models\LeagueStanding` y `LeagueStandingResource`:
  1. Limpia y crea dinámicamente la tabla temporal MySQL `league_standings` (`$table->temporary()`).
  2. Inicializa los 10 equipos a 0 e itera los partidos acumulando puntos (3 victoria / 1 empate / 0 derrota), goles a favor y en contra.
  3. Ordena mediante `ORDER BY points DESC, (goalsScored - goalsAgainst) DESC, goalsScored DESC, goalsAgainst ASC` y devuelve el JSON con `'meta' => 'Classificació mostrada correctament'`.

---

## 8. Verificación Ejecutada

- `php artisan route:list -v --path=api`: **30 rutas API** verificadas con `MultiAuthMiddleware`, `CheckRoleAdminMiddleware`, `CheckRoleMiddleware`, `Api\UserController`, `Api\EventController` y `Auth\*` (igual que la diapositiva 82).
- `php vendor/bin/pint --dirty --format agent`: formato limpio (`passed`).
- `php artisan test --filter=ApiPartBTest --compact` (en [ApiPartBTest.php](file:///d:/Proyecto1%20Tomeu/FootboolIB/tests/Feature/ApiPartBTest.php) contra MySQL 8.4): **7 tests pasados, 416 aserciones, 0 fallos**.

---

## 9. Incidencia de Entorno: Laragon muestra MySQL en verde pero el puerto `3306` está cerrado

### Síntoma
- Al comprobar el puerto en PowerShell (`Get-NetTCPConnection -LocalPort 3306 -State Listen`) devuelve `ObjectNotFound` (no hay ningún proceso escuchando en `3306`), y Laravel falla al conectar (`SQLSTATE[HY000] [2002]`), **a pesar de que la ventana de Laragon muestra el interruptor de `MySQL 8.4.3` en verde en el puerto `3306`**.

### Causa raíz
- En el equipo existe otro servicio de Windows instalado fuera de Laragon llamado **`MySQL80`** (`C:\Program Files\MySQL\MySQL Server 8.0\bin\mysqld.exe`), cuya configuración (`C:\ProgramData\MySQL\MySQL Server 8.0\my.ini`) escucha en los puertos **`3333`** y **`33333`** con su propio `datadir` (`C:/ProgramData/MySQL/MySQL Server 8.0\Data`).
- Laragon comprueba si existe algún proceso llamado `mysqld.exe` activo: al detectar el proceso `mysqld.exe` del servicio `MySQL80`, **marca `MySQL 8.4.3` como encendido en verde** aunque el servidor MySQL de Laragon (`C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe`, donde reside la base de datos `footballib`) no esté arrancado y el puerto `3306` siga cerrado.
- Además, si un arranque previo dejó el archivo `C:\laragon\data\mysql-8.4\WIN-PSUA5JTL9CK.pid` sin cierre limpio, refuerza el falso estado activo en la interfaz.

### Solución aplicada / Cómo arrancarlo correctamente
1. **Arranque directo del MySQL 8.4.3 de Laragon** en una ventana de PowerShell dedicada (manteniéndola abierta mientras se prueba la API):
   ```powershell
   & "C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe" --defaults-file="C:\laragon\bin\mysql\mysql-8.4.3-winx64\my.ini"
   ```
2. **Comprobar que el puerto `3306` ya está escuchando** (con `-ErrorAction SilentlyContinue` para evitar el mensaje de error si aún estuviese detenido):
   ```powershell
   Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue
   ```
3. *(Opcional para gestionarlo desde la interfaz de Laragon)*: apagar el interruptor de MySQL en Laragon, detener el servicio de Windows `MySQL80` si no se necesita, y volver a activar MySQL desde Laragon.

---

## 10. Incidencias en Migraciones, Seeders y Factories (`migrate --seed` / `migrate:fresh --seed`)

Durante la puesta en marcha de la base de datos `footballIB` se detectaron varios problemas encadenados al ejecutar migraciones y seeders:

### 10.1. `Duplicate entry '00000000A' for key 'users.users_dni_unique'` y `Table 'personal_access_tokens' already exists`
- **Síntoma**:
  - Al ejecutar `php artisan migrate --seed` sobre una base de datos ya migrada/poblada previamente, Laravel devolvió `SQLSTATE[42S01]: Base table or view already exists: 1050 Table 'personal_access_tokens' already exists` (registrado en `storage/logs/laravel.log`) y `SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '00000000A' for key 'users.users_dni_unique'`.
- **Causa raíz**:
  - `php artisan migrate --seed` solo ejecuta migraciones pendientes y vuelve a lanzar `DatabaseSeeder` desde cero **sin vaciar** las tablas existentes.
  - `database/seeders/UserSeeder.php` crea el usuario administrador (`'dni' => '00000000A'`) mediante `User::create(...)` sin comprobar si ya existe, chocando con el índice único `users_dni_unique` de `database/migrations/0001_01_01_000000_create_users_table.php` (del mismo modo, `database/seeders/RoleSeeder.php` usa `Role::Create(...)` sin `firstOrCreate`).
- **Solución**:
  - Ejecutar `php artisan migrate:fresh --seed` para eliminar y recrear todas las tablas desde cero antes de ejecutar los seeders (o utilizar `firstOrCreate` / `updateOrCreate` en los seeders si se quieren re-ejecutar sin limpiar la BD).

### 10.2. `Column 'user_id' cannot be null` en `CommentFactory` (y `Class "Database\Factories\Role" not found`)
- **Síntoma**:
  - `Comment::factory(100)->create()` en `database/seeders/DatabaseSeeder.php` falló primero con `Class "Database\Factories\Role" not found` (registrado en `storage/logs/laravel.log` antes de añadir `use App\Models\Role;`) y, tras importarlo, con:
    `SQLSTATE[23000]: Integrity constraint violation: 1048 Column 'user_id' cannot be null`.
- **Causa raíz**:
  - En `database/factories/CommentFactory.php` se consultaba el rol `'visitor'` (`Role::where('name', 'visitor')->value('id')`), mientras que `database/seeders/RoleSeeder.php` y `database/factories/UserFactory.php` utilizan el nombre **`'visitant'`**.
  - Al no encontrar el rol `'visitor'`, `$roleVisitorId` valía `null`, haciendo que `User::where('role_id', $roleVisitorId)->inRandomOrder()->value('id')` devolviese `null`.
- **Solución aplicada**:
  - Sustituir `'visitor'` por `'visitant'` en `database/factories/CommentFactory.php`.

### 10.3. `Column 'event_id' cannot be null` en `CommentFactory` por fallos silenciosos en los seeders (`->toArray()`)
- **Síntoma**:
  - Tras resolver `user_id`, `Comment::factory(100)->create()` falló con `SQLSTATE[23000]: Integrity constraint violation: 1048 Column 'event_id' cannot be null` (y fechas generadas de décadas anteriores como `1980-12-18` o `2001-11-17` al evaluar `dateTimeBetween(null, 'now')`).
- **Causa raíz**:
  - Cinco seeders indexaban sus colecciones con `->keyBy('name')->toArray()` y después accedían a `->id` como si siguieran siendo objetos Eloquent:
    - `database/seeders/ProvinceSeeder.php`
    - `database/seeders/LocationSeeder.php`
    - `database/seeders/RefereeSeeder.php`
    - `database/seeders/PlayerSeeder.php`
    - `database/seeders/EventSeeder.php`
  - Al convertir a array con `->toArray()`:
    1. En PHP falla el acceso a propiedad sobre array (`Attempt to read property "id" on array`).
    2. Además, los modelos (`Country`, `Province`, `Location`, `Team`) definen `protected $hidden = ['id'];`, por lo que `->toArray()` también suprime la clave `'id'`.
  - Como esos seeders capturaban `\Exception` en bloques `try / catch`, la ejecución de `db:seed` no se detenía y dejaba errores silenciosos en `storage/logs/laravel.log` en cascada:
    1. `ProvinceSeeder` y `LocationSeeder` no poblaban provincias ni localidades (`Attempt to read property "id" on array` / `Column 'country_id' cannot be null`).
    2. `RefereeSeeder` registraba `Attempt to read property "id" on array`.
    3. `PlayerSeeder` registraba `Column 'location_id' cannot be null` al intentar crear `Poliesportiu Germans Escalas`, dejando `teams` vacía.
    4. `EventSeeder` registraba `Undefined array key "Atlético Despiste"`, dejando `events` vacía.
    5. Finalmente, en `CommentFactory`, `Event::inRandomOrder()->value('id')` y `$eventDate` devolvían `null`.
- **Solución aplicada**:
  - Se eliminó `->toArray()` en `ProvinceSeeder.php`, `LocationSeeder.php`, `RefereeSeeder.php`, `PlayerSeeder.php` y `EventSeeder.php` para mantener colecciones de modelos Eloquent (`->keyBy('name')`) y poder acceder correctamente a `->id` antes de volver a ejecutar `php artisan migrate:fresh --seed`.

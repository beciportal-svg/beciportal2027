# EduCare API for beciportal

beciportal (BECI's agency portal) needs a small **read-only** API in EduCare (becieducare.com, Laravel).
It does three things:

1. **Students sign in to beciportal with their EduCare account** and see only their own schedule, attendance, level, reports, exams and certificates — the same things they see in EduCare.
2. **Partner agencies see their active students** (synced every hour).
3. **Nothing is ever changed in EduCare.** Every route only reads.

## Security
- Base address: `https://becieducare.com/api/beciportal` (any address works – it is typed into beciportal → Admin Setup → EduCare link).
- Every request carries `Authorization: Bearer <KEY>`. The key is a long random secret stored in EduCare's `.env` (`BECIPORTAL_KEY=...`) and in beciportal. Wrong or missing key → `401`.
- HTTPS only. Answers are JSON. Rate-limit `login` (e.g. Laravel `throttle:10,1`).
- Only the 4 routes below. No student list with personal details, no passports, no payments.

## Routes

### 1. `GET /ping`
Checks the link and the key.
```json
{ "ok": true, "name": "EduCare" }
```

### 2. `POST /login`
beciportal sends what the student typed on its sign-in page. EduCare checks it **exactly like its own login** (same username/email + password, student role only, account active).
```json
// request
{ "username": "student@example.com", "password": "…" }
// answer when correct
{ "ok": true, "student": { "id": "SB12-19166-26", "name": "XI RENYU" } }
// answer when wrong (status 200 or 401)
{ "ok": false }
```
`id` = the EduCare **Student ID** shown on the student profile.

### 3. `GET /students/{id}`
Everything the student sees on their own EduCare page. `{id}` = Student ID from `/login`.
```json
{
  "student": { "id": "SB12-19166-26", "name": "XI RENYU", "campus": "City", "agency": "Super Study", "nationality": "Chinese",
               "course": { "name": "Intensive ESL", "status": "Active", "weeks": 8, "start": "2026-12-06", "end": "2027-01-30" } },
  "level": { "cefr": "A1", "name": "Beginner", "score": 105, "course_level": "PA1 - Foundational",
             "descriptor": "Uses basic words and phrases to introduce oneself…" },
  "schedule": [ { "time": "08:00 - 08:50", "type": "1:1", "subject": "Speaking", "teacher": "Teacher Anna", "room": "701", "book": "Speak Now 1" } ],
  "attendance": {
    "week":    { "start": "2026-11-30", "end": "2026-12-06", "present": 10, "absent": 0, "late": 0, "excused": 0 },
    "overall": { "present": 42, "absent": 1, "late": 2, "excused": 0 },
    "records": [ { "date": "2026-12-04", "class": "08:00 Speaking", "status": "Present" } ]
  },
  "reports":      [ { "title": "Week 2 report", "date": "2026-12-04", "category": "Speaking Prescription", "url": "https://…" } ],
  "exams":        [ { "date": "2026-12-01", "title": "Level test", "course": "Intensive ESL", "score": 105, "url": "https://…" } ],
  "certificates": [ { "title": "Certificate of Completion", "course": "Intensive ESL", "date": "2027-01-30", "url": "https://…" } ]
}
```
- Dates `YYYY-MM-DD`. Empty lists are fine. `url` must be **https** (a signed/expiring link is best, like EduCare's 3-month files).
- `campus`: `EOP`, `City` or `Sparta` (B'Cebu is not part of beciportal).
- Unknown id → `404`.

### 4. `GET /agencies?students=active`
All agencies with their **active** students (status Active in EduCare – same as the dashboard "Active").
```json
{ "agencies": [
  { "id": "123", "name": "ABC Education", "country": "Korea", "email": "contact@abcedu.kr",
    "students": [ { "id": "SB12-19166-26", "name": "XI RENYU", "nationality": "Chinese", "campus": "City",
                    "course": "Intensive ESL", "weeks": 8, "start": "2026-12-06", "end": "2027-01-30" } ] }
] }
```
beciportal shows each agent only their own agency's students. Students who drop off this list are shown as "Finished".

## Laravel example (routes/api.php)
```php
Route::prefix('beciportal')->middleware(['throttle:60,1'])->group(function () {
    Route::middleware(function ($req, $next) {
        abort_unless(hash_equals((string) env('BECIPORTAL_KEY'), (string) $req->bearerToken()), 401);
        return $next($req);
    })->group(function () {
        Route::get('ping', fn () => ['ok' => true, 'name' => 'EduCare']);
        Route::post('login', [BeciportalController::class, 'login'])->middleware('throttle:10,1');
        Route::get('students/{studentId}', [BeciportalController::class, 'student']);
        Route::get('agencies', [BeciportalController::class, 'agencies']);
    });
});
```
`BeciportalController` reuses EduCare's own models/queries for the student profile page (schedule, attendance, Cambridge level, reports, exams, certificate) and the agency list, and returns the JSON above. `login` uses `Auth::validate([...])` (or the same check as EduCare's login) and only accepts users with the **Student** role.

## Test
In beciportal: **Admin Setup → EduCare link** → paste the address and key → **Test** → **Sync agencies & active students now**. Then sign in to beciportal with a student's EduCare account.

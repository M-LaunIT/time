<?php
declare(strict_types=1);

try {
    require __DIR__ . '/app/bootstrap.php';
    $action = $_GET['action'] ?? '';
    if (!is_string($action)) {
        throw new AppError('Unbekannte Aktion.', 404);
    }
    $method = $_SERVER['REQUEST_METHOD'];
    $readActions = ['bootstrap', 'entries', 'export'];
    if (in_array($action, $readActions, true)) {
        if ($method !== 'GET') {
            header('Allow: GET');
            throw new AppError('Diese Aktion ist nur lesend verfügbar.', 405);
        }
        $input = [];
    } else {
        if ($method !== 'POST') {
            header('Allow: POST');
            throw new AppError('Diese Aktion muss per POST aufgerufen werden.', 405);
        }
        require_csrf();
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 20000) {
            throw new AppError('Die Eingabe ist zu groß.', 413);
        }
        try {
            $decoded = json_decode(file_get_contents('php://input'), false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new AppError('Die Eingabe konnte nicht gelesen werden.', 400);
        }
        if (!$decoded instanceof stdClass) {
            throw new AppError('Ungültige Eingabe.', 400);
        }
        $input = get_object_vars($decoded);
    }

    if ($action === 'bootstrap') {
        $initialized = (bool)query('SELECT 1 FROM users LIMIT 1')->fetchColumn();
        $user = null;
        try {
            $user = require_auth();
        } catch (AppError) {
        }
        $data = ['initialized' => $initialized, 'authenticated' => $user !== null, 'csrf' => $_SESSION['csrf'], 'server_now' => time(), 'today' => date('Y-m-d')];
        if ($user) {
            $data += ['user' => ['username' => $user['username'], 'display_name' => $user['display_name']], 'clients' => query('SELECT * FROM clients ORDER BY archived,name COLLATE NOCASE')->fetchAll(), 'projects' => query('SELECT * FROM projects ORDER BY archived,name COLLATE NOCASE')->fetchAll(), 'people' => query('SELECT * FROM people ORDER BY archived,name COLLATE NOCASE')->fetchAll(), 'timer' => current_timer(), 'summary' => summary()];
        }
        json_response($data);
    }

    if ($action === 'setup') {
        throttle();
        if (query('SELECT COUNT(*) FROM users')->fetchColumn()) {
            throw new AppError('Der Zugang ist bereits eingerichtet.', 409);
        }
        $keyFile = $storage . '/setup.key';
        $key = text_field($input, 'setup_key', 128, true);
        if (!is_file($keyFile) || !hash_equals(trim(file_get_contents($keyFile)), $key)) {
            throttle(true);
            throw new AppError('Der Einrichtungscode ist ungültig.', 403);
        }
        $username = text_field($input, 'username', 80, true);
        if (!preg_match('/\A[a-zA-Z0-9._@-]{3,80}\z/D', $username)) {
            throw new AppError('Der Benutzername braucht mindestens 3 Zeichen. Erlaubt sind Buchstaben, Ziffern, Punkt, @, - und _.');
        }
        $name = text_field($input, 'display_name', 100, true);
        $password = $input['password'] ?? '';
        if (!is_string($password)) {
            throw new AppError('Bitte gib ein gültiges Passwort ein.');
        }
        validate_password($password);
        $hash = password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
        transaction(function () use ($username, $name, $hash): void {
            if (query('SELECT COUNT(*) FROM users')->fetchColumn()) {
                throw new AppError('Der Zugang ist bereits eingerichtet.', 409);
            }
            query('INSERT INTO users(id,username,display_name,password_hash) VALUES(1,?,?,?)', [$username, $name, $hash]);
        });
        @unlink($keyFile);
        login_user(query('SELECT * FROM users WHERE id=1')->fetch());
        json_response(['ok' => true]);
    }

    if ($action === 'login') {
        throttle();
        $username = text_field($input, 'username', 80, true);
        $password = $input['password'] ?? '';
        if (!is_string($password) || strlen($password) > 200) {
            throw new AppError('Anmeldung fehlgeschlagen.', 401);
        }
        $user = query('SELECT * FROM users WHERE username=?', [$username])->fetch();
        $valid = password_verify($password, $user['password_hash'] ?? '$2y$12$4MtCz8nV7w2mF.8Nud1l4.8isN5vDVUHvKQLXRNKmVdBM5dEw7.Q2');
        if (!$user || !$valid) {
            throttle(true);
            throw new AppError('Benutzername oder Passwort ist nicht richtig.', 401);
        }
        if (password_needs_rehash($user['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
            query('UPDATE users SET password_hash=? WHERE id=1', [password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)]);
        }
        login_user($user);
        json_response(['ok' => true]);
    }

    $user = require_auth();

    switch ($action) {
        case 'logout':
            $_SESSION = [];
            session_regenerate_id(true);
            json_response(['ok' => true]);

        case 'password':
            $current = $input['current_password'] ?? '';
            $new = $input['new_password'] ?? '';
            if (!is_string($current) || !is_string($new)) {
                throw new AppError('Bitte prüfe die Passworteingabe.');
            }
            throttle();
            if (!password_verify($current, query('SELECT password_hash FROM users WHERE id=1')->fetchColumn())) {
                throttle(true);
                throw new AppError('Das bisherige Passwort ist nicht richtig.');
            }
            validate_password($new);
            query('UPDATE users SET password_hash=?,auth_version=auth_version+1 WHERE id=1', [password_hash($new, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)]);
            login_user(query('SELECT * FROM users WHERE id=1')->fetch());
            json_response(['ok' => true]);

        case 'client_save':
            $id = positive_id($input['id'] ?? null, true);
            $name = text_field($input, 'name', 180, true);
            $note = text_field($input, 'note', 2000);
            transaction(function () use ($id, $name, $note, $input): void {
                if ($id) {
                    $changed = query('UPDATE clients SET name=?,note=?,version=version+1 WHERE id=? AND version=?', [$name, $note, $id, positive_id($input['version'] ?? null)])->rowCount();
                    if (!$changed) {
                        throw new AppError('Der Kunde wurde inzwischen geändert. Bitte lade die Liste neu.', 409);
                    }
                } else {
                    query('INSERT INTO clients(name,note,created_at) VALUES(?,?,?)', [$name, $note, time()]);
                }
            });
            json_response(['ok' => true]);

        case 'client_archive':
        case 'project_archive':
        case 'person_archive':
            $id = positive_id($input['id'] ?? null);
            if (!isset($input['archived']) || !is_bool($input['archived'])) {
                throw new AppError('Bitte prüfe die Eingabe.');
            }
            $isClient = $action === 'client_archive';
            $table = $isClient ? 'clients' : ($action === 'person_archive' ? 'people' : 'projects');
            $column = $isClient ? 'client_id' : ($action === 'person_archive' ? 'person_id' : 'project_id');
            transaction(function () use ($id, $input, $table, $column): void {
                $timerTable = $column === 'person_id' ? 'timer_people' : 'timer';
                if ($input['archived'] && query('SELECT 1 FROM ' . $timerTable . ' WHERE ' . $column . '=?', [$id])->fetchColumn()) {
                    throw new AppError('Bitte stoppe zuerst die laufende Erfassung.');
                }
                if (!query('UPDATE ' . $table . ' SET archived=?,version=version+1 WHERE id=? AND version=?', [(int)$input['archived'], $id, positive_id($input['version'] ?? null)])->rowCount()) {
                    throw new AppError('Der Eintrag wurde inzwischen geändert. Bitte lade die Liste neu.', 409);
                }
            });
            json_response(['ok' => true]);

        case 'person_save':
            $id = positive_id($input['id'] ?? null, true);
            $name = text_field($input, 'name', 180, true);
            $kind = text_field($input, 'kind', 20, true);
            $note = text_field($input, 'note', 2000);
            if (!in_array($kind, ['colleague', 'partner'], true)) {
                throw new AppError('Bitte wähle „Kollege / Kollegin“ oder „Partner / Partnerin“.');
            }
            transaction(function () use ($id, $name, $kind, $note, $input): void {
                if ($id) {
                    if (!query('UPDATE people SET name=?,kind=?,note=?,version=version+1 WHERE id=? AND version=?', [$name, $kind, $note, $id, positive_id($input['version'] ?? null)])->rowCount()) {
                        throw new AppError('Die Person wurde inzwischen geändert. Bitte lade die Liste neu.', 409);
                    }
                } else {
                    query('INSERT INTO people(name,kind,note,created_at) VALUES(?,?,?,?)', [$name, $kind, $note, time()]);
                }
            });
            json_response(['ok' => true]);

        case 'project_save':
            $id = positive_id($input['id'] ?? null, true);
            $clientId = positive_id($input['client_id'] ?? null);
            $name = text_field($input, 'name', 180, true);
            transaction(function () use ($id, $clientId, $name, $input): void {
                if (!query('SELECT 1 FROM clients WHERE id=? AND archived=0', [$clientId])->fetchColumn()) {
                    throw new AppError('Bitte wähle einen aktiven Kunden.');
                }
                if ($id) {
                    if (!query('UPDATE projects SET name=?,version=version+1 WHERE id=? AND client_id=? AND version=?', [$name, $id, $clientId, positive_id($input['version'] ?? null)])->rowCount()) {
                        throw new AppError('Das Projekt wurde inzwischen geändert. Bitte lade die Liste neu.', 409);
                    }
                } else {
                    query('INSERT INTO projects(client_id,name,created_at) VALUES(?,?,?)', [$clientId, $name, time()]);
                }
            });
            json_response(['ok' => true]);

        case 'entry_save':
            $id = positive_id($input['id'] ?? null, true);
            $saved = transaction(function () use ($id, $input): array {
                global $db;
                $existing = $id ? query('SELECT * FROM entries WHERE id=?', [$id])->fetch() : null;
                if ($id && !$existing) {
                    throw new AppError('Der Zeiteintrag wurde nicht gefunden.', 404);
                }
                [$client, $project, $description, $person] = check_assignment($input, $existing ?: null);
                // Editing only the description/assignment of a timer preserves its exact timestamps and seconds.
                if ($existing && $existing['mode'] === 'timer' && ($input['mode'] ?? '') === 'timer') {
                    $values = [valid_date(text_field($input, 'date', 10, true)), 'timer', $existing['started_at'], $existing['ended_at'], $existing['duration_seconds']];
                    if ($values[0] !== $existing['work_date']) {
                        throw new AppError('Wähle zum Ändern des Datums bitte „Dauer“.');
                    }
                } else {
                    $values = time_values($input);
                }
                if ($id) {
                    if (array_key_exists('person_ids', $input)) {
                        throw new AppError('Bitte bearbeite bestehende Buchungen einzeln. Für mehrere Personen eine neue Zeit erfassen.');
                    }
                    $statement = query('UPDATE entries SET client_id=?,project_id=?,description=?,person_id=?,work_date=?,mode=?,started_at=?,ended_at=?,duration_seconds=?,updated_at=?,version=version+1 WHERE id=? AND version=?', array_merge([$client, $project, $description, $person], $values, [time(), $id, positive_id($input['version'] ?? null)]));
                    if (!$statement->rowCount()) {
                        throw new AppError('Diese Zeit wurde auf einem anderen Gerät geändert. Bitte lade die Liste neu.', 409);
                    }
                    return [$id];
                }
                $requestKey = text_field($input, 'request_key', 100, true);
                if (!preg_match('/\A[a-zA-Z0-9-]{16,100}\z/D', $requestKey)) {
                    throw new AppError('Bitte öffne die Zeiteingabe erneut.');
                }
                $people = selected_people($input);
                $payloadHash = hash('sha256', json_encode([$client, $project, $description, $values, $people], JSON_THROW_ON_ERROR));
                $batch = query('SELECT * FROM entry_batches WHERE request_key=?', [$requestKey])->fetch();
                if ($batch) {
                    if (!hash_equals($batch['payload_hash'], $payloadHash)) {
                        throw new AppError('Dieser Entwurf wurde bereits gespeichert. Bitte prüfe die Zeitenliste.', 409);
                    }
                    return json_decode($batch['entry_ids'], true, 16, JSON_THROW_ON_ERROR);
                }
                // Retry compatibility for drafts saved before batch capture existed.
                $previous = query('SELECT * FROM entries WHERE request_key=?', [$requestKey])->fetch();
                if ($previous) {
                    $same = count($people) === 1 && (int)$previous['client_id'] === $client
                        && ($previous['project_id'] === null ? null : (int)$previous['project_id']) === $project
                        && $previous['description'] === $description
                        && ($previous['person_id'] === null ? null : (int)$previous['person_id']) === $people[0]
                        && [$previous['work_date'], $previous['mode'], $previous['started_at'], $previous['ended_at'], (int)$previous['duration_seconds']] === $values;
                    if (!$same) {
                        throw new AppError('Dieser Entwurf wurde bereits gespeichert. Bitte prüfe die Zeitenliste.', 409);
                    }
                    return [(int)$previous['id']];
                }
                $ids = [];
                foreach ($people as $personId) {
                    query('INSERT INTO entries(client_id,project_id,description,person_id,work_date,mode,started_at,ended_at,duration_seconds,created_at,updated_at,request_key) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)', array_merge([$client, $project, $description, $personId], $values, [time(), time(), $requestKey . ':' . ($personId ?? 'self')]));
                    $ids[] = (int)$db->lastInsertId();
                }
                query('INSERT INTO entry_batches(request_key,payload_hash,entry_ids,created_at) VALUES(?,?,?,?)', [$requestKey, $payloadHash, json_encode($ids, JSON_THROW_ON_ERROR), time()]);
                return $ids;
            });
            json_response(['ok' => true, 'id' => $saved[0], 'ids' => $saved, 'saved_entries' => count($saved)]);

        case 'entry_delete':
            $id = positive_id($input['id'] ?? null);
            if (!query('DELETE FROM entries WHERE id=? AND version=?', [$id, positive_id($input['version'] ?? null)])->rowCount()) {
                throw new AppError('Diese Zeit wurde inzwischen geändert. Bitte lade die Liste neu.', 409);
            }
            json_response(['ok' => true]);

        case 'timer_start':
            transaction(function () use ($input): void {
                if (current_timer()) {
                    throw new AppError('Es läuft bereits eine Erfassung. Bitte stoppe sie zuerst.', 409);
                }
                [$client, $project, $description] = check_assignment($input);
                $people = selected_people($input);
                query('INSERT INTO timer(id,token,client_id,project_id,description,person_id,started_at) VALUES(1,?,?,?,?,?,?)', [bin2hex(random_bytes(16)), $client, $project, $description, $people[0], time()]);
                foreach ($people as $personId) {
                    query('INSERT INTO timer_people(timer_id,person_key,person_id) VALUES(1,?,?)', [$personId ?? 0, $personId]);
                }
            });
            json_response(['ok' => true]);

        case 'timer_stop':
            $result = transaction(function () use ($input): array {
                $timer = current_timer();
                if (!$timer || !hash_equals($timer['token'], text_field($input, 'token', 64, true))) {
                    throw new AppError('Die laufende Erfassung wurde auf einem anderen Gerät geändert. Bitte lade die Seite neu.', 409);
                }
                $count = 0;
                $segments = split_interval((int)$timer['started_at'], time());
                foreach ($segments as [$date, $start, $end, $seconds]) {
                    foreach ($timer['person_ids'] as $person) {
                        $personId = $person === 'self' ? null : (int)$person;
                        query('INSERT INTO entries(client_id,project_id,description,person_id,work_date,mode,started_at,ended_at,duration_seconds,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)', [$timer['client_id'], $timer['project_id'], $timer['description'], $personId, $date, 'timer', $start, $end, $seconds, time(), time()]);
                        $count++;
                    }
                }
                query('DELETE FROM timer WHERE id=1');
                return ['saved_entries' => $count, 'saved_people' => count($timer['person_ids']), 'saved_days' => count($segments)];
            });
            json_response(['ok' => true] + $result);

        case 'entries':
        case 'export':
            [$where, $values] = entry_filters();
            if ($action === 'export') {
                $statement = query('SELECT e.*,c.name AS client_name,p.name AS project_name,pe.name AS person_name' . entry_join() . 'WHERE ' . $where . ' ORDER BY e.work_date,e.id', $values);
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="LAUN-IT-Zeiten-' . date('Y-m-d') . '.csv"');
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Datum', 'Person', 'Kunde', 'Projekt / Thema', 'Tätigkeit', 'Von', 'Bis', 'Dauer (h:mm:ss)', 'Stunden (dezimal)'], ';', '"', '');
                while ($row = $statement->fetch()) {
                    $row = serialize_entry($row);
                    $seconds = (int)$row['duration_seconds'];
                    fputcsv($out, array_map('safe_csv', [$row['work_date'], $row['person_name'] ?? $user['display_name'], $row['client_name'], $row['project_name'] ?? '', $row['description'], $row['start_time'] ?? '', $row['end_time'] ?? '', sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60), number_format($seconds / 3600, 4, ',', '')]), ';', '"', '');
                }
                fclose($out);
                exit;
            }
            $page = max(1, min(100000, (int)($_GET['page'] ?? 1)));
            $aggregate = query('SELECT COUNT(*) AS count,COALESCE(SUM(e.duration_seconds),0) AS total_seconds' . entry_join() . ' WHERE ' . $where, $values)->fetch();
            $rows = query('SELECT e.*,c.name AS client_name,p.name AS project_name,pe.name AS person_name' . entry_join() . 'WHERE ' . $where . ' ORDER BY e.work_date DESC,COALESCE(e.started_at,e.created_at) DESC,e.id DESC LIMIT 50 OFFSET ' . (($page - 1) * 50), $values)->fetchAll();
            json_response(['entries' => array_map('serialize_entry', $rows), 'count' => (int)$aggregate['count'], 'total_seconds' => (int)$aggregate['total_seconds'], 'page' => $page, 'pages' => max(1, (int)ceil($aggregate['count'] / 50))]);

        default:
            throw new AppError('Unbekannte Aktion.', 404);
    }
} catch (AppError $error) {
    json_response(['error' => $error->getMessage()], $error->status);
} catch (PDOException $error) {
    if ((int)$error->getCode() === 23000 && str_contains($error->getMessage(), 'UNIQUE')) {
        json_response(['error' => 'Diesen Namen gibt es bereits. Bitte verwende einen anderen.'], 409);
    }
    error_log('LAUN TIME database error: ' . $error->getCode());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Die Daten konnten gerade nicht gespeichert werden. Bitte versuche es erneut.']);
} catch (Throwable $error) {
    error_log('LAUN TIME error: ' . get_class($error) . ' at ' . basename($error->getFile()) . ':' . $error->getLine());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Die Anwendung ist gerade nicht verfügbar. Bitte versuche es erneut.']);
}

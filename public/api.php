<?php
header('Content-Type: application/json; charset=utf-8');

function respond($data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function readText(array $data, string $key, int $limit): string
{
    $value = $data[$key] ?? null;
    $value = is_string($value) ? trim($value) : '';
    if (!preg_match('/^.{1,' . $limit . '}$/usD', $value)) {
        $labels = ['subject' => 'Предмет', 'task' => 'Задание', 'deadline' => 'Сдать до'];
        respond(['error' => "Поле «{$labels[$key]}» должно содержать от 1 до $limit символов."], 422);
    }
    return $value;
}

try {
    $directory = dirname(__DIR__) . '/data';
    if (!is_dir($directory) && !@mkdir($directory) && !is_dir($directory)) {
        respond(['error' => 'Не удалось создать папку для базы данных.'], 500);
    }

    $db = new PDO('sqlite:' . $directory . '/homework.sqlite');
    $db->prepare('CREATE TABLE IF NOT EXISTS homework (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        subject TEXT NOT NULL,
        task TEXT NOT NULL,
        deadline TEXT NOT NULL,
        done INTEGER NOT NULL DEFAULT 0 CHECK (done IN (0, 1))
    )')->execute();

    $method = $_SERVER['REQUEST_METHOD'];
    if ($method === 'GET') {
        $query = $db->prepare('SELECT * FROM homework ORDER BY done, deadline, id');
        $query->execute();
        respond($query->fetchAll(PDO::FETCH_ASSOC));
    }

    if (!in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
        header('Allow: GET, POST, PUT, DELETE');
        respond(['error' => 'Метод не поддерживается.'], 405);
    }

    if ($method !== 'POST') {
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            respond(['error' => 'Неверный номер задания.'], 400);
        }
        if ($method === 'DELETE') {
            $query = $db->prepare('DELETE FROM homework WHERE id = ?');
            $query->execute([$id]);
            if (!$query->rowCount()) {
                respond(['error' => 'Задание не найдено.'], 404);
            }
            respond(['id' => $id]);
        }
    }

    $data = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        respond(['error' => 'Ожидаются данные задания.'], 400);
    }
    $subject = readText($data, 'subject', 60);
    $task = readText($data, 'task', 300);
    $deadline = readText($data, 'deadline', 10);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $deadline);
    if (!$date || $date->format('Y-m-d') !== $deadline || $deadline < '0001-01-01') {
        respond(['error' => 'Укажите существующую дату в формате ГГГГ-ММ-ДД.'], 422);
    }
    $done = $data['done'] ?? 0;
    if (!in_array($done, [0, 1], true)) {
        respond(['error' => 'Статус должен быть 0 или 1.'], 422);
    }

    if ($method === 'POST') {
        $query = $db->prepare('INSERT INTO homework (subject, task, deadline, done) VALUES (?, ?, ?, ?)');
        $query->execute([$subject, $task, $deadline, $done]);
        respond(['id' => (int) $db->lastInsertId()], 201);
    }

    $query = $db->prepare('UPDATE homework SET subject = ?, task = ?, deadline = ?, done = ? WHERE id = ?');
    $query->execute([$subject, $task, $deadline, $done, $id]);
    if (!$query->rowCount()) {
        respond(['error' => 'Задание не найдено.'], 404);
    }
    respond(['id' => $id]);
} catch (JsonException $error) {
    respond(['error' => 'Некорректный JSON.'], 400);
} catch (PDOException $error) {
    error_log($error->getMessage());
    respond(['error' => 'Ошибка базы данных.'], 500);
}


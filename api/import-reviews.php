<?php

/**
 * API для импорта отзывов из CSV файла
 * Поддерживает откат при ошибках
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../libs/Database.php';
require_once __DIR__ . '/../libs/Managers.php';

try {
    // Проверка метода запроса
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            'success' => false,
            'message' => 'Только POST запросы разрешены'
        ]);
        exit;
    }

    // Получаем параметры
    $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : null;
    
    if (!$projectId || $projectId <= 0) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Некорректный ID проекта'
        ]);
        exit;
    }

    // Проверяем наличие файла
    if (!isset($_FILES['csvFile']) || $_FILES['csvFile']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Ошибка при загрузке файла'
        ]);
        exit;
    }

    $csvFile = $_FILES['csvFile'];
    
    // Проверяем размер файла (максимум 10 MB)
    if ($csvFile['size'] > 10 * 1024 * 1024) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Размер файла превышает 10 MB'
        ]);
        exit;
    }

    // Проверяем расширение файла
    $ext = strtolower(pathinfo($csvFile['name'], PATHINFO_EXTENSION));
    if ($ext !== 'csv') {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Допускается только CSV формат'
        ]);
        exit;
    }

    // Инициализируем БД
    $db = Database::getInstance();
    $db->selectDatabase();
    $projectManager = new ProjectManager();
    $reviewManager = new ReviewManager();

    // Проверяем существование проекта
    $project = $projectManager->getById($projectId);
    if (!$project) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Проект не найден'
        ]);
        exit;
    }

    // Начинаем транзакцию для отката при ошибках
    $db->getConnection()->beginTransaction();

    // Excel в русской локали сохраняет CSV в Windows-1251, а в БД пишем UTF-8
    $content = file_get_contents($csvFile['tmp_name']);
    if ($content === false) {
        throw new Exception('Не удалось открыть файл');
    }
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1251');
    }
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, $content);
    rewind($handle);

    // Определяем разделитель по строке заголовка (Excel в русской локали даёт ';')
    $firstLine = (string)fgets($handle);
    $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
    rewind($handle);

    // Пропускаем UTF-8 BOM, если он есть
    if (fread($handle, 3) !== "\xEF\xBB\xBF") {
        rewind($handle);
    }

    // Читаем заголовок CSV
    $headers = fgetcsv($handle, 0, $delimiter);
    
    if ($headers === false || empty($headers)) {
        throw new Exception('Файл CSV пуст или некорректный формат');
    }

    // Нормализуем заголовки (убираем пробелы и приводим в нижний регистр)
    $headers = array_map('trim', $headers);
    $headers = array_map('strtolower', $headers);

    // Требуемые колонки
    $requiredColumns = ['project_id', 'source', 'date', 'reviewer_name', 'text', 'rating'];
    $optionalColumns = ['reviewer_avatar'];

    // Проверяем наличие всех обязательных колонок
    $missingColumns = array_diff($requiredColumns, $headers);
    if (!empty($missingColumns)) {
        throw new Exception('Отсутствуют обязательные колонки: ' . implode(', ', $missingColumns));
    }

    // Создаем map для индексов колонок
    $columnIndexes = array_flip($headers);

    $imported = 0;
    $skipped = 0;
    $lineNumber = 1; // Считаем заголовок строкой 1
    $errors = [];

    // Читаем и импортируем строки
    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
        $lineNumber++;

        // Пропускаем пустые строки
        if (empty(array_filter($row))) {
            continue;
        }

        try {
            if (count($row) !== count($headers)) {
                throw new Exception('Неверное количество колонок: в заголовке ' . count($headers) . ', в строке ' . count($row));
            }

            // Нормализуем данные
            $rowData = array_combine($headers, array_map('trim', $row));

            // Получаем значения
            $csvProjectId = (int)$rowData['project_id'];
            $source = $rowData['source'] ?? '';
            $date = $rowData['date'] ?? null;
            $reviewerName = $rowData['reviewer_name'] ?? '';
            $text = $rowData['text'] ?? '';
            $rating = (int)($rowData['rating'] ?? 0);
            $reviewerAvatar = $rowData['reviewer_avatar'] ?? null;

            // Валидируем project_id в CSV
            if ($csvProjectId !== $projectId) {
                throw new Exception("project_id в CSV ($csvProjectId) не совпадает с указанным ($projectId)");
            }

            // Валидируем обязательные поля
            if (empty($source)) {
                throw new Exception('source не может быть пустым');
            }

            if (empty($reviewerName)) {
                throw new Exception('reviewer_name не может быть пустым');
            }

            if (trim($text) === '') {
                $skipped++;
                continue;
            }

            if ($rating === 0) {
                $skipped++;
                continue;
            }

            if ($rating < 1 || $rating > 5) {
                throw new Exception('rating должен быть в диапазоне 1-5');
            }

            // Дата только в формате ДД.ММ.ГГГГ (время 00:00:00). Обратная проверка отсекает 7.3.2026 и 31.02.2026
            if (!empty($date)) {
                $dateObj = DateTime::createFromFormat('!d.m.Y', $date);
                if ($dateObj === false || $dateObj->format('d.m.Y') !== $date) {
                    throw new Exception('Некорректная дата «' . $date . '». Нужен формат ДД.ММ.ГГГГ, например 07.03.2026');
                }
                $date = $dateObj->format('Y-m-d H:i:s');
            }

            // Вставляем отзыв
            $result = $reviewManager->create(
                $projectId,
                $source,
                $reviewerName,
                $text,
                $rating,
                $reviewerAvatar,
                $date
            );

            if (!$result) {
                throw new Exception('Ошибка при вставке в БД');
            }

            $imported++;

        } catch (Throwable $e) {
            // Откатываем транзакцию при первой ошибке
            $db->getConnection()->rollBack();
            fclose($handle);

            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Ошибка при импорте: ' . $e->getMessage(),
                'error_line' => $lineNumber,
                'imported' => 0,
                'total' => $lineNumber - 1
            ]);
            exit;
        }
    }

    fclose($handle);

    // Коммитим транзакцию
    $db->getConnection()->commit();

    // Логируем успешный импорт
    logImport($projectId, $imported);

    echo json_encode([
        'success' => true,
        'message' => 'Импорт успешно завершен',
        'imported' => $imported,
        'skipped' => $skipped,
        'total' => $lineNumber - 1
    ]);

} catch (Throwable $e) {
    // Откатываем транзакцию при любой критической ошибке
    try {
        $db->getConnection()->rollBack();
    } catch (Exception $ex) {
        // Игнорируем ошибку отката, если транзакция уже завершена
    }

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Критическая ошибка: ' . $e->getMessage()
    ]);
}

/**
 * Логирует успешный импорт
 */
function logImport($projectId, $count)
{
    $logFile = __DIR__ . '/../logs/imports.log';
    $logDir = dirname($logFile);
    
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    
    if (is_writable($logDir) || is_writable($logFile)) {
        $logEntry = sprintf(
            "[%s] Импорт успешен - Project ID: %d, Импортировано отзывов: %d, IP: %s\n",
            date('Y-m-d H:i:s'),
            $projectId,
            $count,
            $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        );
        @file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
    }
}
?>

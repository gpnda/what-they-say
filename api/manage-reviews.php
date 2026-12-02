<?php

/**
 * API для управления отзывами (видимость, удаление, редактирование)
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../libs/Database.php';
require_once __DIR__ . '/../libs/Managers.php';

try {
    // Получаем action
    $action = $_GET['action'] ?? $_POST['action'] ?? null;
    $reviewId = (int)($_GET['review_id'] ?? $_POST['review_id'] ?? 0);

    if (!$action || !$reviewId) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Отсутствуют требуемые параметры'
        ]);
        exit;
    }

    $db = Database::getInstance();
    $db->selectDatabase();
    $reviewManager = new ReviewManager();

    // Проверяем существование отзыва
    $review = $reviewManager->getById($reviewId);
    if (!$review) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Отзыв не найден'
        ]);
        exit;
    }

    switch ($action) {
        case 'toggle_visibility':
            // Переключаем видимость отзыва
            $result = $reviewManager->toggleVisibility($reviewId);
            if ($result) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Видимость отзыва изменена',
                    'visible' => !$review['visible']
                ]);
            } else {
                throw new Exception('Ошибка при изменении видимости');
            }
            break;

        case 'hide':
            // Скрывает отзыв
            if ($review['visible']) {
                $reviewManager->update($reviewId, ['visible' => 0]);
                echo json_encode([
                    'success' => true,
                    'message' => 'Отзыв скрыт',
                    'visible' => false
                ]);
            } else {
                echo json_encode([
                    'success' => true,
                    'message' => 'Отзыв уже скрыт',
                    'visible' => false
                ]);
            }
            break;

        case 'show':
            // Показывает отзыв
            if (!$review['visible']) {
                $reviewManager->update($reviewId, ['visible' => 1]);
                echo json_encode([
                    'success' => true,
                    'message' => 'Отзыв показан',
                    'visible' => true
                ]);
            } else {
                echo json_encode([
                    'success' => true,
                    'message' => 'Отзыв уже виден',
                    'visible' => true
                ]);
            }
            break;

        case 'delete':
            // Удаляет отзыв
            $result = $reviewManager->delete($reviewId);
            if ($result) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Отзыв удален'
                ]);
            } else {
                throw new Exception('Ошибка при удалении отзыва');
            }
            break;

        case 'update':
            // Редактирует отзыв
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                echo json_encode([
                    'success' => false,
                    'message' => 'Используйте POST для обновления'
                ]);
                exit;
            }

            $updateData = [];

            if (isset($_POST['reviewer_name']) && !empty($_POST['reviewer_name'])) {
                $updateData['reviewer_name'] = $_POST['reviewer_name'];
            }

            if (isset($_POST['text']) && !empty($_POST['text'])) {
                $updateData['text'] = $_POST['text'];
            }

            if (isset($_POST['rating'])) {
                $rating = (int)$_POST['rating'];
                if ($rating >= 1 && $rating <= 5) {
                    $updateData['rating'] = $rating;
                }
            }

            if (isset($_POST['visible'])) {
                $updateData['visible'] = $_POST['visible'] ? 1 : 0;
            }

            if (empty($updateData)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Нет данных для обновления'
                ]);
                exit;
            }

            $result = $reviewManager->update($reviewId, $updateData);
            if ($result) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Отзыв обновлен'
                ]);
            } else {
                throw new Exception('Ошибка при обновлении отзыва');
            }
            break;

        default:
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Неизвестное действие'
            ]);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>

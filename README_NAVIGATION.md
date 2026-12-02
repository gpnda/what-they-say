# Навигация по проекту

| Что нужно | Куда смотреть |
|-----------|---------------|
| Общее описание, запуск, виджет | [README.md](README.md) |
| Выложить на сервер (FTP) | [DEPLOY_CHECKLIST.md](DEPLOY_CHECKLIST.md) |
| Админ-панель: импорт CSV, управление отзывами, статистика | [admin/README.md](admin/README.md) |
| Пример CSV для импорта | [admin/example.csv](admin/example.csv) |
| Скрипт тестирования импорта | [admin/test-import.sh](admin/test-import.sh) |

## Локальный запуск

```bash
npm start   # php -S localhost:8000 -t .
```

Админка: http://localhost:8000/admin/

## Формат CSV для импорта

- Обязательные колонки: `project_id`, `source`, `date`, `reviewer_name`, `text`, `rating`. Необязательная: `reviewer_avatar`.
- Разделитель `,` или `;`, кодировка UTF-8 (BOM допустим).
- `date`: `ДД.ММ.ГГГГ`, например `07.03.2026`.
- `rating`: 1–5. Строки с пустым текстом или рейтингом 0 пропускаются; остальные ошибки откатывают весь файл.
- `project_id` в CSV должен совпадать с проектом, выбранным в форме импорта.

## Импорт через curl

```bash
curl -X POST -F "project_id=1" -F "csvFile=@admin/example.csv" http://localhost:8000/api/import-reviews.php
```

<?php

declare(strict_types=1);

require_once __DIR__ . '/../../queries.php';

function getHomepageBanners(PDO $database, int $limit): array
{
    return preparedQuery($database, <<<'SQL'
        SELECT id, slug, title, subtitle, image_path, link_path, button_text, sort_order
        FROM banners WHERE is_active = 1
        ORDER BY sort_order ASC, id ASC LIMIT :limit
        SQL, ['limit' => $limit])->fetchAll();
}

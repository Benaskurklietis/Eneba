<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/database.php';

// Original geometric SVG placeholders, with no third-party artwork or logos.
// Existing assets are never overwritten, so future licensed covers are safe.
function writePlaceholder(string $path, string $svg): void
{
    if (is_file($path)) {
        return;
    }
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create image directory: ' . $directory);
    }
    if (file_put_contents($path, $svg . "\n") === false) {
        throw new RuntimeException('Cannot write placeholder: ' . $path);
    }
}

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    $publicDirectory = dirname(__DIR__, 2) . '/frontend/public';
    $products = getDatabase()->query('SELECT id, name, type, image_path FROM products ORDER BY id')->fetchAll();
    if ($products === []) {
        throw new RuntimeException('Initialize the database before generating placeholders.');
    }

    foreach ($products as $product) {
        $name = htmlspecialchars($product['name'], ENT_QUOTES | ENT_XML1, 'UTF-8');
        $label = $product['type'] === 'game' ? 'VIDEO GAME' : 'DEMO GIFT CARD';
        $hue = ((int) $product['id'] * 37) % 360;
        $titleLines = '';
        foreach (explode("\n", wordwrap($product['name'], 22, "\n")) as $index => $line) {
            $escaped = htmlspecialchars($line, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $y = 350 + $index * 42;
            $titleLines .= '<tspan x="32" y="' . $y . '">' . $escaped . '</tspan>';
        }

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="480" height="640" viewBox="0 0 480 640" role="img" aria-labelledby="title description">
  <title id="title">Temporary placeholder: {$name}</title>
  <desc id="description">Original geometric demo artwork. This is not an official game cover or redeemable gift card.</desc>
  <rect width="480" height="640" fill="hsl({$hue}, 40%, 16%)"/>
  <circle cx="370" cy="150" r="180" fill="hsl({$hue}, 55%, 35%)"/>
  <circle cx="370" cy="150" r="110" fill="none" stroke="#ffffff" stroke-opacity=".25" stroke-width="2"/>
  <path d="M32 230 L150 112 L268 230" fill="none" stroke="#fae281" stroke-width="12"/>
  <g font-family="system-ui, sans-serif" fill="#ffffff">
    <text x="32" y="55" font-size="18" letter-spacing="2">{$label}</text>
    <text font-size="30" font-weight="700">{$titleLines}</text>
    <text x="32" y="577" font-size="17" fill="#fae281">TEMPORARY PLACEHOLDER</text>
    <text x="32" y="608" font-size="15">Demo only · No official artwork</text>
  </g>
</svg>
SVG;
        writePlaceholder($publicDirectory . $product['image_path'], $svg);
    }

    writePlaceholder($publicDirectory . '/images/banners/catalog.svg', <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" width="1440" height="480" viewBox="0 0 1440 480" role="img" aria-labelledby="title">
  <title id="title">Original geometric banner placeholder</title>
  <rect width="1440" height="480" fill="#20113e"/>
  <circle cx="1200" cy="230" r="330" fill="#4e287c"/>
  <circle cx="1200" cy="230" r="210" fill="none" stroke="#fae281" stroke-width="8"/>
  <path d="M870 360 L1060 170 L1250 360" fill="none" stroke="#ffffff" stroke-opacity=".3" stroke-width="12"/>
</svg>
SVG);
    echo "Local placeholders are ready (existing files preserved).\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Placeholder generation failed: ' . $error->getMessage() . "\n");
    exit(1);
}

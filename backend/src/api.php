<?php

declare(strict_types=1);

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/services/products.php';
require_once __DIR__ . '/services/filters.php';
require_once __DIR__ . '/services/homepage/banners.php';
require_once __DIR__ . '/services/homepage/best-sellers.php';
require_once __DIR__ . '/services/homepage/deals.php';

function handleApiRequest(PDO $database, string $method, string $path, array $query = []): array
{
    $startedTransaction = false;
    try {
        $route = [
            '/api/health' => 'health',
            '/api/products' => 'products',
            '/api/filters' => 'filters',
            '/api/homepage/banners' => 'banners',
            '/api/homepage/best-sellers' => 'best-sellers',
            '/api/homepage/deals' => 'deals',
        ][$path] ?? null;
        $idText = null;
        if ($route === null && preg_match('#^/api/products/([^/]+)(/offers)?$#D', $path, $matches)) {
            $route = isset($matches[2]) ? 'offers' : 'product';
            $idText = $matches[1];
        }
        if ($route === null) {
            throw new ApiException(404, 'endpoint_not_found', 'Endpoint not found.');
        }
        if ($method !== 'GET') {
            throw new ApiException(405, 'method_not_allowed', 'Method not allowed.');
        }

        // All queries for one request see the same snapshot, including catalog
        // rows plus the total count and all the filter option queries.
        $database->beginTransaction();
        $startedTransaction = true;
        switch ($route) {
            case 'products':
                $response = getProductCatalog($database, catalogParameters($query));
                break;
            case 'product':
            case 'offers':
                validateQueryKeys($query, []);
                $id = integerParameter($idText, 'id', 1, 2147483647);
                $response = apiSuccess($route === 'product'
                    ? getProductDetails($database, $id) : getProductOffers($database, $id));
                break;
            case 'filters':
                validateQueryKeys($query, []);
                $response = apiSuccess(getFilterOptions($database));
                break;
            case 'banners':
                $response = apiSuccess(getHomepageBanners($database, homepageLimit($query)));
                break;
            case 'best-sellers':
                $response = apiSuccess(getHomepageBestSellers($database, homepageLimit($query)));
                break;
            case 'deals':
                $response = apiSuccess(getHomepageDeals($database, homepageLimit($query)));
                break;
            case 'health':
                validateQueryKeys($query, []);
                $database->query('SELECT 1')->fetchColumn();
                $response = apiSuccess([
                    'status' => 'ok',
                    'message' => 'React and PHP are connected.',
                    'database' => ['driver' => 'sqlite', 'status' => 'connected'],
                ]);
                break;
        }
        $database->commit();
        return $response;
    } catch (Throwable $error) {
        if ($startedTransaction && $database->inTransaction()) {
            $database->rollBack();
        }
        return apiExceptionResponse($error);
    }
}

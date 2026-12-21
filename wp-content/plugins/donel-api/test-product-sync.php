<?php

if (!defined('ABSPATH')) {
    exit;
}

// Проверяем, что необходимые классы загружены.
if (
    !class_exists('\Donel_API\Product\Product_Sync')
    || !class_exists('\Donel_API\Product\Product_Categories')
    || !class_exists('\Donel_API\Product\Product_Images')
) {
    exit("FAIL: Не загружены классы плагина.\n");
}

/**
 * Mock API. Реальные запросы Donel не выполняются.
 */
class Donel_Test_Api_Client extends \Donel_API\API\Api_Client
{
    public static array $product_data = [];

    public function get_product(
        string $guid = '',
        string $article = ''
    ) {
        return [
            'status' => 200,
            'data'   => self::$product_data,
        ];
    }
}

/**
 * Mock категорий.
 */
class Donel_Test_Product_Categories extends \Donel_API\Product\Product_Categories
{
    public static $result;
    public static int $calls = 0;

    public function sync_product_categories(int $product_id)
    {
        self::$calls++;

        return self::$result;
    }
}

/**
 * Mock изображений.
 */
class Donel_Test_Product_Images extends \Donel_API\Product\Product_Images
{
    public static $result;
    public static int $calls = 0;

    public function __construct()
    {
        // Не запускаем родительскую инициализацию.
    }

    public function sync_product_images(
        int $product_id,
        array $images,
        string $guid
    ) {
        self::$calls++;

        return self::$result;
    }
}

$scenarios = [
    [
        'name' => 'Успешная синхронизация',
        'categories_error' => false,
        'images_error' => false,
        'expected_categories' => true,
        'expected_images' => true,
    ],
    [
        'name' => 'Ошибка категорий',
        'categories_error' => true,
        'images_error' => false,
        'expected_categories' => false,
        'expected_images' => true,
    ],
    [
        'name' => 'Ошибка изображений',
        'categories_error' => false,
        'images_error' => true,
        'expected_categories' => true,
        'expected_images' => false,
    ],
];

$passed = 0;
$failed = 0;

foreach ($scenarios as $scenario) {
    $product_id = 0;

    try {
        // Создаём временный товар.
        $product = new WC_Product_Simple();

        $sku = 'DONEL-MOCK-' . wp_generate_password(8, false, false);

        $product->set_name('Старое название');
        $product->set_description('Старое полное описание');
        $product->set_short_description('Ручное краткое описание');
        $product->set_sku($sku);

        $product_id = $product->save();

        // Подготавливаем mock-ответ API.
        $guid = wp_generate_uuid4();

        Donel_Test_Api_Client::$product_data = [
            'GUID'        => $guid,
            'article'     => $sku,
            'name'        => 'Новое название из Donel',
            'description' => 'Новое полное описание из Donel',
            'images'      => [
                ['mock' => true],
            ],
        ];

        // Настраиваем результат категорий.
        Donel_Test_Product_Categories::$calls = 0;

        Donel_Test_Product_Categories::$result =
            $scenario['categories_error']
            ? new WP_Error(
                'mock_categories_error',
                'Тестовая ошибка категорий.'
            )
            : [
                'created'  => 1,
                'reused'   => 0,
                'assigned' => 1,
            ];

        // Настраиваем результат изображений.
        Donel_Test_Product_Images::$calls = 0;

        Donel_Test_Product_Images::$result =
            $scenario['images_error']
            ? new WP_Error(
                'mock_images_error',
                'Тестовая ошибка изображений.'
            )
            : [
                'main_id' => 123,
                'gallery' => [124, 125],
            ];

        $api = new Donel_Test_Api_Client('mock-token');

        $categories = new Donel_Test_Product_Categories($api);
        $images = new Donel_Test_Product_Images();

        $sync = new \Donel_API\Product\Product_Sync(
            $api,
            $images,
            $categories
        );

        // Запускаем синхронизацию с mock-компонентами.
        $result = $sync->sync_product($product_id);

        $checks = [];

        $checks[] = !is_wp_error($result);

        if (!is_wp_error($result)) {
            $checks[] =
                $result['categories']['success']
                === $scenario['expected_categories'];

            $checks[] =
                $result['images']['success']
                === $scenario['expected_images'];
        }

        // Оба компонента должны быть вызваны независимо от ошибок.
        $checks[] = Donel_Test_Product_Categories::$calls === 1;
        $checks[] = Donel_Test_Product_Images::$calls === 1;

        // Проверяем сохранённые данные товара.
        $updated_product = wc_get_product($product_id);

        $checks[] =
            $updated_product->get_name()
            === 'Новое название из Donel';

        $checks[] =
            $updated_product->get_description()
            === 'Новое полное описание из Donel';

        // Краткое описание и SKU не должны измениться.
        $checks[] =
            $updated_product->get_short_description()
            === 'Ручное краткое описание';

        $checks[] =
            $updated_product->get_sku() === $sku;

        if (!in_array(false, $checks, true)) {
            $passed++;
            echo "PASS: {$scenario['name']}\n";
        } else {
            $failed++;
            echo "FAIL: {$scenario['name']}\n";

            if (is_wp_error($result)) {
                echo "  Ошибка: {$result->get_error_message()}\n";
            }

            echo "  Проверки: "
                . count(array_filter($checks))
                . '/'
                . count($checks)
                . "\n";
        }
    } catch (Throwable $error) {
        $failed++;

        echo "FAIL: {$scenario['name']}\n";
        echo "  Исключение: {$error->getMessage()}\n";
    } finally {
        // Удаляем временный товар.
        if ($product_id > 0) {
            wp_delete_post($product_id, true);
        }
    }
}

echo "\n";
echo "Результат: {$passed}/3 сценариев пройдено.\n";
echo "Ошибок: {$failed}.\n";

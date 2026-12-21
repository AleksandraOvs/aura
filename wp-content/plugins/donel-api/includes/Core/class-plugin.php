<?php

namespace Donel_API\Core;

if (!defined('ABSPATH')) {
    exit;
}

use Donel_API\Admin\Admin;
use Donel_API\API\Api_Client;
use Donel_API\Product\Product_Images;
use Donel_API\Product\Product_Sync;
use Donel_API\Product\Product_Taxonomies;
use Donel_API\Product\Product_Categories;
use Donel_API\Product\Product_Importer;

class Plugin
{
    private static ?Plugin $instance = null;

    private ?Admin $admin = null;

    private ?Api_Client $api_client = null;

    private ?Product_Images $product_images = null;

    private ?Product_Sync $product_sync = null;

    private ?Product_Taxonomies $product_taxonomies = null;

    private ?Product_Categories $product_categories = null;

    private ?Product_Importer $product_importer = null;

    public static function instance(): Plugin
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function init(): void
    {
        // Получаем токен API из настроек.
        $settings = get_option('donel_api_settings', []);
        $token = $settings['api_token'] ?? '';

        // Создаём API-клиент.
        $this->api_client = new Api_Client($token);

        // Регистрируем таксономию серий товаров.
        $this->product_taxonomies = new Product_Taxonomies();
        $this->product_taxonomies->init();

        // Компоненты работы с товарами.
        $this->product_images = new Product_Images();

        $this->product_categories = new Product_Categories(
            $this->api_client
        );

        $this->product_sync = new Product_Sync(
            $this->api_client,
            $this->product_images,
            $this->product_categories
        );

        $this->product_importer = new Product_Importer(
            $this->api_client,
            $this->product_sync
        );

        if (is_admin()) {
            $this->admin = new Admin(
                $this->product_sync,
                $this->product_importer
            );
        }
    }
}

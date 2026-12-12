<?php

namespace Supplier_Importer\Import;

if (!defined('ABSPATH')) {
    exit;
}

use WC_Product;
use Supplier_Importer\Product\Product_Data;
use Supplier_Importer\Product\Product_Meta;
use Supplier_Importer\Product\Product_Categories;
use Supplier_Importer\Product\Product_Attributes;
use Supplier_Importer\Product\Product_Images;
use Supplier_Importer\Product\Product_Brand;
use Supplier_Importer\Product\Supplier_Product_Meta;

class Product_Updater
{
    private $product_meta;
    private $product_categories;
    private $product_attributes;
    private $product_images;
    private $product_brand;
    private $supplier_product_meta;
    private $process_categories;
    private $process_attributes;

    public function __construct(
        $process_categories = true,
        $process_attributes = true
    ) {
        $this->process_categories = (bool) $process_categories;
        $this->process_attributes = (bool) $process_attributes;

        $this->product_meta = new Product_Meta();
        $this->product_categories = new Product_Categories();
        $this->product_attributes = new Product_Attributes();
        $this->product_images = new Product_Images();
        $this->product_brand = new Product_Brand();
        $this->supplier_product_meta = new Supplier_Product_Meta();
    }

    /**
     * Обновить существующий товар.
     *
     * @param WC_Product  $product
     * @param Product_Data $product_data
     *
     * @return WC_Product
     */
    public function update(
        WC_Product $product,
        Product_Data $product_data
    ) {


        $sku = trim((string) $product_data->get_sku());

        if ($sku !== '') {
            $existing_product_id = wc_get_product_id_by_sku($sku);

            if (
                $existing_product_id
                && (int) $existing_product_id !== (int) $product->get_id()
            ) {
                throw new \RuntimeException(
                    sprintf(
                        'Нельзя обновить товар ID %d: SKU "%s" '
                            . 'уже используется другим товаром ID %d.',
                        $product->get_id(),
                        $sku,
                        $existing_product_id
                    )
                );
            }
        }

        $sku = $product_data->get_sku();

        $start = microtime(true);

        $this->update_basic_data(
            $product,
            $product_data
        );

        \Supplier_Importer\Core\Logger::info(
            'UPDATE DEBUG: basic_data SKU=' . $sku
                . ', time=' . round(microtime(true) - $start, 2) . ' sec'
        );

        // Назначаем бренду товара значение из данных поставщика.
        $start = microtime(true);

        $brand = trim((string) $product_data->get('brand', ''));

        if ($brand !== '') {
            $this->product_brand->assign(
                $product,
                $brand
            );
        }

        \Supplier_Importer\Core\Logger::info(
            'UPDATE DEBUG: brand SKU=' . $sku
                . ', brand=' . $product_data->get('brand', '')
                . ', time=' . round(microtime(true) - $start, 2) . ' sec'
        );


        $start = microtime(true);

        if ($this->process_categories) {
            try {
                $category_path = trim(
                    (string) $product_data->get('category', '')
                );

                if ($category_path !== '') {
                    $this->product_categories->assign(
                        $product,
                        $category_path,
                        $product_data->get_supplier(),
                        $product_data->get('source_category', '')
                    );
                }

                \Supplier_Importer\Core\Logger::info(
                    'UPDATE DEBUG: categories START SKU=' . $sku
                        . ', path=' . (string) $category_path
                );

                \Supplier_Importer\Core\Logger::info(
                    'SUPPLIER DEBUG: ' . wp_json_encode([
                        'supplier' => $product_data->get_supplier(),
                    ], JSON_UNESCAPED_UNICODE)
                );

                \Supplier_Importer\Core\Logger::info(
                    'UPDATE DEBUG: categories SKU=' . $sku
                        . ', time=' . round(microtime(true) - $start, 2) . ' sec'
                );
            } catch (\Throwable $e) {
                \Supplier_Importer\Core\Logger::info(
                    'UPDATE ERROR: categories SKU=' . $sku
                        . ', message=' . $e->getMessage()
                        . ', file=' . $e->getFile()
                        . ', line=' . $e->getLine()
                );

                throw $e;
            }
        }


        if ($this->process_attributes) {
            $start = microtime(true);

            $attributes = $product_data->get_attributes();

            $excluded_taxonomies =
                $product_data->get_excluded_taxonomies();

            if (!empty($excluded_taxonomies)) {
                foreach ($excluded_taxonomies as $taxonomy) {
                    unset($attributes[$taxonomy]);
                }
            }

            $this->product_attributes->assign(
                $product,
                $attributes
            );

            \Supplier_Importer\Core\Logger::info(
                'UPDATE DEBUG: attributes SKU=' . $sku
                    . ', excluded=' . wp_json_encode(
                        $excluded_taxonomies,
                        JSON_UNESCAPED_UNICODE
                    )
                    . ', time=' . round(microtime(true) - $start, 2) . ' sec'
            );
        }

        $start = microtime(true);

        $product->save();

        \Supplier_Importer\Core\Logger::info(
            'UPDATE DEBUG: save_1 SKU=' . $sku
                . ', time=' . round(microtime(true) - $start, 2) . ' sec'
        );

        $start = microtime(true);

        $this->update_supplier_meta(
            $product,
            $product_data
        );

        $this->supplier_product_meta->update(
            $product,
            $product_data
        );

        \Supplier_Importer\Core\Logger::info(
            'UPDATE DEBUG: supplier_meta SKU=' . $sku
                . ', time=' . round(microtime(true) - $start, 2) . ' sec'
        );

        $start = microtime(true);

        $this->product_images->assign(
            $product,
            $product_data->get_images()
        );

        \Supplier_Importer\Core\Logger::info(
            'UPDATE DEBUG: images SKU=' . $sku
                . ', time=' . round(microtime(true) - $start, 2) . ' sec'
        );

        $start = microtime(true);

        $product->save();

        \Supplier_Importer\Core\Logger::info(
            'UPDATE DEBUG: save_2 SKU=' . $sku
                . ', time=' . round(microtime(true) - $start, 2) . ' sec'
        );

        \Supplier_Importer\Core\Logger::info(
            'UPDATE DEBUG: END SKU=' . $sku
        );

        return $product;
    }

    /**
     * Обновить основные данные товара.
     */
    private function update_basic_data(
        WC_Product $product,
        Product_Data $product_data
    ) {
        $product->set_name(
            $product_data->get_name()
        );

        $product->set_sku(
            $product_data->get_sku()
        );

        $description = $product_data->get(
            'description',
            ''
        );

        if ($description !== '') {
            $product->set_description(
                $description
            );
        }

        /*
         * Цена обновляется только если поставщик
         * действительно передал её.
         */
        if ($product_data->has_price()) {
            $product->set_regular_price(
                (string) $product_data->get_price()
            );
        }

        if ($product_data->has_stock()) {
            $product->set_manage_stock(true);
            $product->set_stock_quantity($product_data->get_stock());
        }

        // Специальная обработка наличия для Crystal Lux.
        if ($product_data->get_supplier() === 'crystal_lux') {
            $meta = $product_data->get_meta();
            $discontinued = (
                isset($meta['discontinued'])
                && $meta['discontinued'] === true
            );

            if ($discontinued) {
                // Снят с производства — публикуем, но купить нельзя.
                $product->set_stock_status('outofstock');
            } elseif ($product_data->has_stock()) {
                // Если количество указано в файле поставщика.
                $stock = (float) $product_data->get_stock();

                $product->set_stock_status(
                    $stock > 0 ? 'instock' : 'outofstock'
                );
            }
        }
    }


    /**
     * Обновить мета-данные поставщика.
     */
    private function update_supplier_meta(
        WC_Product $product,
        Product_Data $product_data
    ) {
        $this->product_meta->set_supplier(
            $product,
            $product_data->get_supplier()
        );

        $this->product_meta->set_supplier_id(
            $product,
            $product_data->get_supplier_id()
        );

        $this->product_meta->set_barcode(
            $product,
            $product_data->get('barcode', '')
        );
    }
}

<?php

namespace Supplier_Importer\Product;

if (!defined('ABSPATH')) {
    exit;
}

use InvalidArgumentException;
use WC_Product;

class Supplier_Product_Meta
{
    /**
     * Сохранить дополнительные метаданные поставщика.
     *
     * @param WC_Product  $product
     * @param Product_Data $product_data
     *
     * @return void
     */
    public function update(
        WC_Product $product,
        Product_Data $product_data
    ) {
        $supplier = $product_data->get_supplier();

        if ($supplier === 'crystal_lux') {
            $this->update_crystal_lux($product, $product_data);
            return;
        }

        if (in_array($supplier, ['maytoni', 'lightstar'], true)) {
            $this->update_supplier_documents(
                $product,
                $product_data,
                $supplier
            );
        }
    }

    /**
     * Сохранить признак снятия с производства Crystal Lux.
     */
    private function update_crystal_lux(
        WC_Product $product,
        Product_Data $product_data
    ) {
        $meta = $product_data->get_meta();

        if (!array_key_exists('discontinued', $meta)) {
            return;
        }

        if (!is_bool($meta['discontinued'])) {
            throw new InvalidArgumentException(
                'Поле discontinued для Crystal Lux должно иметь булево значение.'
            );
        }

        $product_id = $product->get_id();

        if (!$product_id) {
            throw new InvalidArgumentException(
                'Невозможно сохранить метаданные: товар ещё не сохранён.'
            );
        }

        update_post_meta(
            $product_id,
            '_supplier_discontinued',
            $meta['discontinued'] ? 'yes' : 'no'
        );
    }


    private function update_supplier_documents(
        WC_Product $product,
        Product_Data $product_data,
        $supplier
    ) {
        $product_id = $product->get_id();

        if (!$product_id) {
            throw new InvalidArgumentException(
                'Невозможно сохранить документы: товар ещё не сохранён.'
            );
        }

        $meta = $product_data->get_meta();

        $documents = [
            'certificate' => [
                'number' => 'certificate_number',
                'url' => 'certificate_url',
                'label' => 'Сертификат',
            ],
            'declaration' => [
                'number' => 'declaration_number',
                'url' => 'declaration_url',
                'label' => 'Декларация',
            ],
        ];

        $links = [];

        foreach ($documents as $document) {
            $number = trim((string) ($meta[$document['number']] ?? ''));
            $url = trim((string) ($meta[$document['url']] ?? ''));

            if ($number === '') {
                continue;
            }

            if ($url !== '') {
                $url = esc_url_raw($url);

                if (wp_http_validate_url($url)) {
                    $content = sprintf(
                        '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                        esc_url($url),
                        esc_html($number)
                    );
                } else {
                    $content = esc_html($number);
                }
            } else {
                $content = esc_html($number);
            }

            $links[] = sprintf(
                '<li><strong>%s:</strong> %s</li>',
                esc_html($document['label']),
                $content
            );
        }

        // Инструкция — отдельный документ без номера.
        $instruction_url = trim((string) ($meta['instruction'] ?? ''));

        if ($instruction_url !== '') {
            $instruction_url = esc_url_raw($instruction_url);

            if (wp_http_validate_url($instruction_url)) {
                $links[] = sprintf(
                    '<li><a href="%s" target="_blank" rel="noopener noreferrer">Инструкция</a></li>',
                    esc_url($instruction_url)
                );
            }
        }

        $start_marker = '<!-- supplier-importer:' . $supplier . '-documents:start -->';
        $end_marker = '<!-- supplier-importer:' . $supplier . '-documents:end -->';

        $short_description = $product->get_short_description('edit');

        $pattern = '/' . preg_quote($start_marker, '/') .
            '.*?' .
            preg_quote($end_marker, '/') . '/s';

        $short_description = preg_replace(
            $pattern,
            '',
            $short_description
        );

        $short_description = trim($short_description);

        if ($links) {
            $documents_html = $start_marker
                . "\n<ul class=\"product-instructions__documents\">\n"
                . implode("\n", $links)
                . "\n</ul>\n"
                . $end_marker;

            $short_description = $short_description !== ''
                ? $short_description . "\n\n" . $documents_html
                : $documents_html;
        }

        $product->set_short_description($short_description);
    }
}

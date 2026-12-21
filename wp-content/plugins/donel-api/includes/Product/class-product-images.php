<?php

namespace Donel_API\Product;

if (!defined('ABSPATH')) {
    exit;
}


class Product_Images
{
    private const MAX_SIZE = 1200;
    private const WEBP_QUALITY = 85;

    /**
     * Скачать изображение и конвертировать в WebP.
     */
    public function download_image(
        string $url,
        string $guid,
        int $image_num = 1,
        string $batch_id = ''
    ) {
        if (!wp_is_uuid($guid)) {
            return new \WP_Error(
                'invalid_guid',
                'Некорректный GUID товара.'
            );
        }


        if ($batch_id === '') {
            $batch_id = wp_generate_uuid4();
        }

        if (!wp_is_uuid($batch_id)) {
            return new \WP_Error(
                'invalid_batch_id',
                'Некорректный идентификатор загрузки изображений.'
            );
        }


        if (empty($url) || !wp_http_validate_url($url)) {
            return new \WP_Error(
                'invalid_image_url',
                'Некорректный URL изображения.'
            );
        }

        // Скачиваем оригинал.
        $response = wp_remote_get($url, [
            'timeout'     => 60,
            'redirection' => 5,
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code !== 200) {
            return new \WP_Error(
                'image_download_failed',
                'Ошибка скачивания изображения. HTTP: ' . $status_code
            );
        }

        $image_data = wp_remote_retrieve_body($response);

        if (empty($image_data)) {
            return new \WP_Error(
                'empty_image',
                'Получен пустой файл изображения.'
            );
        }

        // Создаём временный файл.
        $temp_file = wp_tempnam('donel-image');

        if (!$temp_file) {
            return new \WP_Error(
                'temp_file_failed',
                'Не удалось создать временный файл.'
            );
        }

        if (file_put_contents($temp_file, $image_data) === false) {
            @unlink($temp_file);

            return new \WP_Error(
                'temp_file_write_failed',
                'Не удалось записать временный файл.'
            );
        }

        // Для изображений Donel принудительно используем GD.
        $force_gd = static function ($editors) {
            return ['WP_Image_Editor_GD'];
        };

        add_filter('wp_image_editors', $force_gd, PHP_INT_MAX);

        $editor = wp_get_image_editor($temp_file);

        remove_filter('wp_image_editors', $force_gd, PHP_INT_MAX);

        if (is_wp_error($editor)) {
            @unlink($temp_file);
            return $editor;
        }

        // Получаем исходные размеры.
        $size = $editor->get_size();

        if (
            empty($size['width'])
            || empty($size['height'])
        ) {
            @unlink($temp_file);

            return new \WP_Error(
                'image_dimensions_failed',
                'Не удалось определить размеры изображения.'
            );
        }

        // Уменьшаем только изображения, превышающие максимальный размер.
        // Маленькие изображения сохраняем без увеличения.
        if (
            $size['width'] > self::MAX_SIZE
            || $size['height'] > self::MAX_SIZE
        ) {
            $resized = $editor->resize(
                self::MAX_SIZE,
                self::MAX_SIZE,
                false
            );

            if (is_wp_error($resized)) {
                @unlink($temp_file);
                return $resized;
            }
        }
        // Настраиваем качество WebP.
        $editor->set_quality(self::WEBP_QUALITY);

        // Создаём директорию товара.
        $upload_dir = wp_upload_dir();

        $target_dir = trailingslashit($upload_dir['basedir'])
            . 'donel-api/'
            . $guid
            . '/'
            . $batch_id;

        if (!wp_mkdir_p($target_dir)) {
            @unlink($temp_file);

            return new \WP_Error(
                'directory_creation_failed',
                'Не удалось создать директорию изображений.'
            );
        }

        // Проверяем реальный путь каталога, чтобы не записывать файлы
        // за пределами uploads через символические ссылки.
        $real_basedir = realpath($upload_dir['basedir']);
        $real_target_dir = realpath($target_dir);

        if ($real_basedir === false || $real_target_dir === false) {
            @unlink($temp_file);

            return new \WP_Error(
                'invalid_image_directory',
                'Не удалось определить реальный путь директории изображений.'
            );
        }

        $real_basedir = trailingslashit(
            wp_normalize_path($real_basedir)
        );

        $real_target_dir = trailingslashit(
            wp_normalize_path($real_target_dir)
        );

        $is_inside_uploads = PHP_OS_FAMILY === 'Windows'
            ? strncasecmp(
                $real_target_dir,
                $real_basedir,
                strlen($real_basedir)
            ) === 0
            : strpos($real_target_dir, $real_basedir) === 0;

        if (!$is_inside_uploads) {
            @unlink($temp_file);

            return new \WP_Error(
                'invalid_image_directory',
                'Директория изображений находится за пределами uploads.'
            );
        }

        $filename = 'image-' . $image_num . '.webp';

        $target_file = trailingslashit($target_dir) . $filename;

        // Сохраняем WebP.
        $saved = $editor->save($target_file, 'image/webp');

        @unlink($temp_file);
        if (is_wp_error($saved)) {
            return $saved;
        }

        if (
            empty($saved['path'])
            || !is_file($saved['path'])
        ) {
            return new \WP_Error(
                'image_save_failed',
                'Не удалось сохранить WebP-изображение.'
            );
        }

        $filesize = filesize($saved['path']);

        if ($filesize === false) {
            return new \WP_Error(
                'image_filesize_failed',
                'Не удалось определить размер изображения.'
            );
        }

        return [
            'file'      => $saved['path'],
            'url' => trailingslashit($upload_dir['baseurl'])
                . 'donel-api/'
                . $guid
                . '/'
                . $batch_id
                . '/'
                . $filename,
            'width'     => $saved['width'],
            'height'    => $saved['height'],
            'mime_type' => $saved['mime-type'],
            'filesize' => $filesize,
        ];
    }



    public function get_product_images(array $images): array
    {
        $result = [];
        $has_main = false;

        foreach ($images as $image) {
            if (!is_array($image)) {
                continue;
            }

            $url = $image['url'] ?? '';

            if (empty($url) || !is_string($url)) {
                continue;
            }

            // Главное изображение — только первое с ismain=1 из Main_images.
            if (strpos($url, '/Main_images/') !== false) {
                $is_main = !empty($image['ismain']) && !$has_main;

                if ($is_main) {
                    $has_main = true;
                }

                $result[] = [
                    'url'       => $url,
                    'is_main'   => $is_main,
                    'image_num' => count($result) + 1,
                ];

                continue;
            }

            // Дополнительные изображения — из Full_images.
            if (strpos($url, '/Full_images/') !== false) {
                $result[] = [
                    'url'       => $url,
                    'is_main'   => false,
                    'image_num' => count($result) + 1,
                ];
            }
        }

        return $result;
    }



    /**
     * Скачать все изображения товара.
     */
    public function download_product_images(
        array $images,
        string $guid
    ) {
        if (!wp_is_uuid($guid)) {
            return new \WP_Error(
                'invalid_guid',
                'Некорректный GUID товара.'
            );
        }

        $batch_id = wp_generate_uuid4();

        $product_images = $this->get_product_images($images);

        $result = [
            'main'     => null,
            'gallery'  => [],
            'batch_id' => $batch_id,
        ];

        if (empty($product_images)) {
            return $result;
        }

        foreach ($product_images as $image) {
            $downloaded = $this->download_image(
                $image['url'],
                $guid,
                $image['image_num'],
                $batch_id
            );

            if (is_wp_error($downloaded)) {
                $result['errors'][] = [
                    'url'   => $image['url'],
                    'error' => $downloaded->get_error_message(),
                ];

                continue;
            }

            $downloaded['is_main'] = $image['is_main'];

            if ($image['is_main']) {
                $result['main'] = $downloaded;
            } else {
                $result['gallery'][] = $downloaded;
            }
        }

        return $result;
    }


    /**
     * Зарегистрировать изображение Donel в медиабиблиотеке.
     */
    public function register_image(
        array $image,
        string $guid
    ) {
        if (!wp_is_uuid($guid)) {
            return new \WP_Error(
                'invalid_guid',
                'Некорректный GUID товара.'
            );
        }

        $file = $image['file'] ?? '';

        if (empty($file) || !is_file($file)) {
            return new \WP_Error(
                'image_file_not_found',
                'Файл изображения не найден.'
            );
        }

        $upload_dir = wp_upload_dir();

        $basedir = trailingslashit(
            wp_normalize_path($upload_dir['basedir'])
        );

        $normalized_file = wp_normalize_path($file);

        // Проверяем реальные пути с учётом симлинков.
        $real_basedir = realpath($basedir);
        $real_file = realpath($normalized_file);

        if ($real_basedir === false || $real_file === false) {
            return new \WP_Error(
                'invalid_image_path',
                'Не удалось определить реальный путь изображения.'
            );
        }

        $real_basedir = trailingslashit(
            wp_normalize_path($real_basedir)
        );

        $real_file = wp_normalize_path($real_file);

        $is_inside_uploads = PHP_OS_FAMILY === 'Windows'
            ? strncasecmp(
                $real_file,
                $real_basedir,
                strlen($real_basedir)
            ) === 0
            : strpos($real_file, $real_basedir) === 0;

        if (!$is_inside_uploads) {
            return new \WP_Error(
                'invalid_image_path',
                'Файл находится за пределами uploads.'
            );
        }

        $relative_path = ltrim(
            substr($normalized_file, strlen($basedir)),
            '/'
        );

        // Ищем уже зарегистрированное вложение.
        $existing = get_posts([
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_query'     => [
                [
                    'key'   => '_wp_attached_file',
                    'value' => $relative_path,
                ],
            ],
        ]);

        if (!empty($existing)) {
            return (int) $existing[0];
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';

        $filename = basename($file);

        $attachment_id = wp_insert_attachment(
            [
                'post_mime_type' => 'image/webp',
                'post_title'     => sanitize_file_name(
                    pathinfo($filename, PATHINFO_FILENAME)
                ),
                'post_status'    => 'inherit',
            ],
            $file,
            0,
            true
        );

        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }

        update_post_meta(
            $attachment_id,
            '_donel_api_image',
            1
        );

        update_post_meta(
            $attachment_id,
            '_donel_guid',
            $guid
        );

        // Для изображений Donel создаём только миниатюру 300 × 300 px.
        $donel_image_sizes = static function (
            array $new_sizes,
            array $image_meta,
            int $attachment_id
        ): array {
            if (
                get_post_meta($attachment_id, '_donel_api_image', true) != 1
            ) {
                return $new_sizes;
            }

            return [
                'woocommerce_thumbnail' => [
                    'width'  => 300,
                    'height' => 300,
                    'crop'   => true,
                ],
            ];
        };

        add_filter(
            'intermediate_image_sizes_advanced',
            $donel_image_sizes,
            PHP_INT_MAX,
            3
        );

        try {
            $metadata = wp_generate_attachment_metadata(
                $attachment_id,
                $file
            );
        } finally {
            remove_filter(
                'intermediate_image_sizes_advanced',
                $donel_image_sizes,
                PHP_INT_MAX
            );
        }

        if (is_wp_error($metadata)) {
            wp_delete_attachment($attachment_id, true);

            return $metadata;
        }

        if (empty($metadata) || !is_array($metadata)) {
            wp_delete_attachment($attachment_id, true);
            return new \WP_Error(
                'attachment_metadata_failed',
                'Не удалось создать метаданные изображения.'
            );
        }

        if (!empty($metadata)) {
            wp_update_attachment_metadata(
                $attachment_id,
                $metadata
            );
        }

        return $attachment_id;
    }


    /**
     * Синхронизировать изображения существующего товара WooCommerce.
     */
    public function sync_product_images(
        int $product_id,
        array $images,
        string $guid
    ) {
        if (!wp_is_uuid($guid)) {
            return new \WP_Error(
                'invalid_guid',
                'Некорректный GUID товара.'
            );
        }

        if (!function_exists('wc_get_product')) {
            return new \WP_Error(
                'woocommerce_not_available',
                'WooCommerce недоступен.'
            );
        }

        $product = wc_get_product($product_id);

        if (!$product) {
            return new \WP_Error(
                'product_not_found',
                'Товар WooCommerce не найден.'
            );
        }

        // Скачиваем изображения.
        $downloaded = $this->download_product_images(
            $images,
            $guid
        );

        if (is_wp_error($downloaded)) {
            return $downloaded;
        }

        // При любой ошибке не меняем текущие изображения товара.
        if (!empty($downloaded['errors'])) {
            $this->cleanup_batch_images(
                $guid,
                $downloaded['batch_id']
            );

            return new \WP_Error(
                'image_download_errors',
                'Не все изображения удалось скачать. Текущие изображения товара сохранены.',
                $downloaded['errors']
            );
        }

        if (
            empty($downloaded['main'])
            && empty($downloaded['gallery'])
        ) {
            return [
                'success'   => true,
                'skipped'   => true,
                'message'   => 'Нет подходящих изображений. Текущие изображения сохранены.',
                'product_id' => $product_id,
            ];
        }

        // Регистрируем главное изображение.
        $new_main_id = null;

        if (!empty($downloaded['main'])) {
            $new_main_id = $this->register_image(
                $downloaded['main'],
                $guid
            );

            if (is_wp_error($new_main_id)) {
                $this->cleanup_batch_images(
                    $guid,
                    $downloaded['batch_id']
                );

                return $new_main_id;
            }
        }

        // Регистрируем изображения галереи.
        $new_gallery_ids = [];

        foreach ($downloaded['gallery'] as $image) {
            $attachment_id = $this->register_image(
                $image,
                $guid
            );
            if (is_wp_error($attachment_id)) {
                $this->cleanup_batch_images(
                    $guid,
                    $downloaded['batch_id']
                );

                return $attachment_id;
            }

            $new_gallery_ids[] = (int) $attachment_id;
        }

        // Получаем текущие изображения товара.
        $current_main_id = (int) $product->get_image_id();

        $current_gallery_ids = array_map(
            'intval',
            $product->get_gallery_image_ids()
        );

        // Сохраняем ручное главное изображение в галерее.
        if (
            $current_main_id
            && !$this->is_donel_image($current_main_id, $guid)
        ) {
            $current_gallery_ids[] = $current_main_id;
        }

        // Убираем из галереи старые изображения Donel этого товара.
        $manual_gallery_ids = [];

        foreach ($current_gallery_ids as $attachment_id) {
            if (!$this->is_donel_image($attachment_id, $guid)) {
                $manual_gallery_ids[] = $attachment_id;
            }
        }

        // Формируем итоговую галерею.
        $gallery_ids = array_unique(
            array_merge(
                $manual_gallery_ids,
                $new_gallery_ids
            )
        );

        // Главное изображение не должно дублироваться в галерее.
        $main_id = $new_main_id ?: $current_main_id;

        if ($main_id) {
            $gallery_ids = array_diff(
                $gallery_ids,
                [$main_id]
            );
        }

        // Обновляем товар.
        if ($new_main_id) {
            $product->set_image_id($new_main_id);
        }

        $product->set_gallery_image_ids(
            array_values($gallery_ids)
        );

        $product->save();

        // Удаляем устаревшие вложения Donel этого товара.
        $this->cleanup_old_donel_images(
            $guid,
            $product_id,
            array_filter(
                array_merge(
                    [$main_id],
                    $new_gallery_ids
                )
            )
        );

        return [
            'product_id' => $product_id,
            'main_id'    => $new_main_id ?: $current_main_id,
            'gallery'    => array_values($gallery_ids),
        ];
    }


    /**
     * Проверить, принадлежит ли изображение Donel указанному товару.
     */
    private function is_donel_image(
        int $attachment_id,
        string $guid
    ): bool {
        return (
            get_post_meta(
                $attachment_id,
                '_donel_api_image',
                true
            ) == 1
            && get_post_meta(
                $attachment_id,
                '_donel_guid',
                true
            ) === $guid
        );
    }

    /**
     * Удалить файлы и вложения конкретной партии изображений.
     */

    private function cleanup_batch_images(
        string $guid,
        string $batch_id
    ): void {
        if (!wp_is_uuid($guid) || !wp_is_uuid($batch_id)) {
            return;
        }

        $relative_prefix = 'donel-api/' . $guid . '/' . $batch_id . '/';

        $upload_dir = wp_upload_dir();

        $basedir = trailingslashit(
            wp_normalize_path($upload_dir['basedir'])
        );

        $batch_dir = wp_normalize_path(
            $basedir . $relative_prefix
        );

        // Проверяем исходный путь.
        if (
            strpos($batch_dir, $basedir) !== 0
            || !is_dir($batch_dir)
            || is_link($batch_dir)
        ) {
            return;
        }

        // Проверяем реальные пути с учётом симлинков.
        $real_basedir = realpath($basedir);
        $real_batch_dir = realpath($batch_dir);

        if ($real_basedir === false || $real_batch_dir === false) {
            return;
        }

        $real_basedir = trailingslashit(
            wp_normalize_path($real_basedir)
        );

        $real_batch_dir = trailingslashit(
            wp_normalize_path($real_batch_dir)
        );

        $is_inside_uploads = PHP_OS_FAMILY === 'Windows'
            ? strncasecmp(
                $real_batch_dir,
                $real_basedir,
                strlen($real_basedir)
            ) === 0
            : strpos($real_batch_dir, $real_basedir) === 0;

        if (!$is_inside_uploads) {
            return;
        }

        $batch_dir = rtrim($real_batch_dir, '/');

        // Удаляем вложения только после успешной проверки пути.
        $attachments = get_posts([
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => [
                [
                    'key'   => '_donel_api_image',
                    'value' => 1,
                ],
                [
                    'key'   => '_donel_guid',
                    'value' => $guid,
                ],
            ],
        ]);

        foreach ($attachments as $attachment_id) {
            $attachment_id = (int) $attachment_id;

            $attached_file = get_post_meta(
                $attachment_id,
                '_wp_attached_file',
                true
            );

            if (
                is_string($attached_file)
                && strpos($attached_file, $relative_prefix) === 0
            ) {
                wp_delete_attachment($attachment_id, true);
            }
        }

        // Удаляем оставшиеся файлы партии.
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $batch_dir,
                \FilesystemIterator::SKIP_DOTS
            ),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $path = $item->getPathname();

            if ($item->isLink()) {
                @unlink($path);
            } elseif ($item->isDir()) {
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($batch_dir);
    }



    /**
     * Удалить старые изображения Donel, которые больше не используются.
     */
    private function cleanup_old_donel_images(
        string $guid,
        int $product_id,
        array $keep_ids
    ): void {
        $attachments = get_posts([
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => [
                [
                    'key'   => '_donel_api_image',
                    'value' => 1,
                ],
                [
                    'key'   => '_donel_guid',
                    'value' => $guid,
                ],
            ],
        ]);

        $keep_ids = array_map('intval', $keep_ids);

        foreach ($attachments as $attachment_id) {
            $attachment_id = (int) $attachment_id;

            if (in_array($attachment_id, $keep_ids, true)) {
                continue;
            }

            // Не удаляем изображение, если оно используется другим товаром.
            if (
                $this->is_image_used_by_other_product(
                    $attachment_id,
                    $product_id
                )
            ) {
                continue;
            }

            wp_delete_attachment($attachment_id, true);
        }
    }


    /**
     * Проверить использование изображения другими товарами.
     */
    private function is_image_used_by_other_product(
        int $attachment_id,
        int $product_id
    ): bool {
        global $wpdb;

        $sql = $wpdb->prepare(
            "SELECT COUNT(*)
            FROM {$wpdb->posts} AS posts
            INNER JOIN {$wpdb->postmeta} AS meta
                ON posts.ID = meta.post_id
            WHERE posts.post_type IN ('product', 'product_variation')
                AND posts.post_status != 'trash'
                AND posts.ID != %d
                AND (
                    (
                        meta.meta_key = '_thumbnail_id'
                        AND meta.meta_value = %d
                    )
                    OR
                    (
                        meta.meta_key = '_product_image_gallery'
                        AND FIND_IN_SET(%s, meta.meta_value) > 0
                    )
                )",
            $product_id,
            $attachment_id,
            (string) $attachment_id
        );

        return (int) $wpdb->get_var($sql) > 0;
    }
}

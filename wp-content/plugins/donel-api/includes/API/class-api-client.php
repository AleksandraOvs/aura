<?php

namespace Donel_API\API;

if (!defined('ABSPATH')) {
    exit;
}

class Api_Client
{
    private string $base_url = 'https://panel.donel.su/api/v1/';

    private string $token;

    public function __construct(string $token)
    {
        $this->token = trim($token);
    }

    /**
     * Выполнить POST-запрос к API Donel.
     *
     * @param string $endpoint
     * @param array  $data
     *
     * @return array|\WP_Error
     */
    public function post(string $endpoint, array $data = [])
    {
        if ($this->token === '') {
            return new \WP_Error(
                'donel_api_empty_token',
                'Не указан токен API.'
            );
        }

        $url = $this->base_url . ltrim($endpoint, '/');

        $response = wp_remote_post($url, [
            'timeout' => 30,
            'headers' => [
                'Authorization' => $this->token,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ],
            'body' => wp_json_encode($data),
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($status_code < 200 || $status_code >= 300) {
            return new \WP_Error(
                'donel_api_http_error',
                sprintf(
                    'Ошибка API Donel. HTTP %d: %s',
                    $status_code,
                    wp_strip_all_tags($body)
                ),
                [
                    'status' => $status_code,
                    'body'   => $body,
                ]
            );
        }

        $decoded = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return new \WP_Error(
                'donel_api_invalid_json',
                'API Donel вернул некорректный JSON.'
            );
        }

        return [
            'status' => $status_code,
            'data'   => $decoded,
        ];
    }

    /**
     * Получить список брендов и серий.
     *
     * @return array|\WP_Error
     */
    public function get_brands()
    {
        return $this->post('brands');
    }

    /**
     * Проверить подключение к API.
     *
     * @return array|\WP_Error
     */
    public function test_connection()
    {
        return $this->get_brands();
    }


    /**
     * Получить структуру категорий бренда.
     *
     * @param string $brand_guid
     * @param bool   $include_products
     *
     * @return array|\WP_Error
     */
    public function get_structure(
        string $brand_guid,
        bool $include_products = false
    ) {
        if (!wp_is_uuid($brand_guid)) {
            return new \WP_Error(
                'donel_api_invalid_guid',
                'Передан некорректный GUID бренда.'
            );
        }

        return $this->post('structure', [
            'brand'    => $brand_guid,
            'products' => $include_products ? 1 : 0,
        ]);
    }

    /**
     * Получить информацию о товаре по GUID или артикулу.
     *
     * @param string $guid
     * @param string $article
     *
     * @return array|\WP_Error
     */
    public function get_product(
        string $guid = '',
        string $article = ''
    ) {
        $guid = trim($guid);
        $article = trim($article);

        if ($guid === '' && $article === '') {
            return new \WP_Error(
                'donel_api_empty_product_identifier',
                'Не указан GUID или артикул товара.'
            );
        }

        if ($guid !== '' && !wp_is_uuid($guid)) {
            return new \WP_Error(
                'donel_api_invalid_product_guid',
                'Передан некорректный GUID товара.'
            );
        }

        $data = [];

        if ($guid !== '') {
            $data['GUID'] = $guid;
        }

        if ($article !== '') {
            $data['article'] = $article;
        }

        return $this->post('product', $data);
    }
}

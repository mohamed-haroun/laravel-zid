<?php

namespace MohamedHaroun\Zid\Resources;

use Generator;

/**
 * Scopes (from Zid's docs): products.read for reads; check the endpoint pages
 * for the write scope your app needs.
 */
class Products extends Resource
{
    /**
     * GET /products/
     *
     * Documented filters include page, page_size, search, is_published,
     * in_stock, quantity, quantity__gte, quantity__lte, price, price__gt,
     * price__lt, categories, ordering (created_at|updated_at), extended,
     * structure, product_class, barcode, id__in, brand, deleted.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('products/', $filters, true);
    }

    /**
     * Walk every page of List Products. The response carries "results" and a
     * "next" link, which is null on the last page.
     *
     * @param  array<string, mixed>  $filters
     * @return Generator<int, array<string, mixed>>
     */
    public function each(array $filters = [], int $pageSize = 100): Generator
    {
        $page = 1;

        do {
            $response = $this->list($filters + ['page' => $page, 'page_size' => $pageSize]);

            foreach ($response['results'] ?? [] as $product) {
                yield $product;
            }

            $page++;
        } while (! empty($response['next']));
    }

    /**
     * GET /products/{id}/
     *
     * @return array<string, mixed>
     */
    public function find(string $id): array
    {
        return $this->client->get('products/'.rawurlencode($id).'/', [], true);
    }

    /**
     * POST /products/ . The payload is sent as given; see Zid's Create Product
     * page for the fields it accepts.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return $this->client->post('products/', $data, true);
    }

    /**
     * PATCH /products/{id}/
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(string $id, array $data): array
    {
        return $this->client->patch('products/'.rawurlencode($id).'/', $data, true);
    }

    /**
     * DELETE /products/{id}/
     *
     * @return array<string, mixed>
     */
    public function delete(string $id): array
    {
        return $this->client->delete('products/'.rawurlencode($id).'/', [], true);
    }
}

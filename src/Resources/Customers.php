<?php

namespace MohamedHaroun\Zid\Resources;

use Generator;

class Customers extends Resource
{
    /**
     * GET /managers/store/customers (scope third_customers_read)
     *
     * @param  array<string, mixed>  $filters  page, per_page, search_term, type, gender, telephone, ...
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('managers/store/customers', $filters);
    }

    /**
     * Read the whole list with Zid's documented cursor pagination: first call
     * after=0, then after=<next_cursor>; stop when next_cursor is null or a
     * page comes back shorter than per_page.
     *
     * @param  array<string, mixed>  $filters  Do not pass page, order_by or sort_by here.
     * @return Generator<int, array<string, mixed>>
     */
    public function each(array $filters = [], int $perPage = 1000): Generator
    {
        $after = '0';

        do {
            $response = $this->list($filters + ['after' => $after, 'per_page' => $perPage]);
            $customers = $response['customers'] ?? [];

            foreach ($customers as $customer) {
                yield $customer;
            }

            $after = $response['next_cursor'] ?? null;
        } while ($after !== null && count($customers) >= $perPage);
    }

    /**
     * GET /managers/store/customers/{id}
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id): array
    {
        return $this->client->get('managers/store/customers/'.rawurlencode((string) $id));
    }

    /**
     * POST /managers/store/customers (scope third_customers_write). The payload
     * is sent as given; see Zid's Add Customer page for its fields.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return $this->client->post('managers/store/customers', $data);
    }

    /**
     * PUT /managers/store/customers/{id}
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(int|string $id, array $data): array
    {
        return $this->client->put('managers/store/customers/'.rawurlencode((string) $id), $data);
    }

    /**
     * DELETE /managers/store/customers/{id}
     *
     * @return array<string, mixed>
     */
    public function delete(int|string $id): array
    {
        return $this->client->delete('managers/store/customers/'.rawurlencode((string) $id));
    }
}

<?php

namespace MohamedHaroun\Zid\Resources;

use Generator;

class Orders extends Resource
{
    /**
     * Statuses listed in Zid's Change Order Status docs.
     */
    public const STATUSES = [
        'new', 'preparing', 'ready', 'indelivery', 'delivered',
        'cancelled', 'reversed', 'reverse_in_progress', 'partially_reversed',
    ];

    /**
     * GET /managers/store/orders (scope orders.read)
     *
     * page and per_page (max 100) are required by Zid; they default to 1 and 15
     * here. Documented filters include payload_type (use "default" to get
     * products inside each order), order_status, payment_method, customer_id,
     * date_from, date_to, sort_by, order_by, status, search_term,
     * date_attribute, order_id, source.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(array $filters = []): array
    {
        return $this->client->get('managers/store/orders', $filters + ['page' => 1, 'per_page' => 15]);
    }

    /**
     * Walk every page of List Orders. Zid pages by number here, not by cursor:
     * stop when a page comes back shorter than per_page.
     *
     * @param  array<string, mixed>  $filters  Do not pass page or per_page.
     * @return Generator<int, array<string, mixed>>
     */
    public function each(array $filters = [], int $perPage = 100): Generator
    {
        $page = 1;
        $seen = 0;
        $total = null;

        do {
            $response = $this->list($filters + ['page' => $page, 'per_page' => $perPage]);
            $orders = $response['orders'] ?? [];

            foreach ($orders as $order) {
                $seen++;
                yield $order;
            }

            if (is_numeric($response['grand_total'] ?? null)) {
                $total = (int) $response['grand_total'];
            }

            $page++;
        } while ($orders !== [] && ($total === null ? count($orders) >= $perPage : $seen < $total));
    }

    /**
     * GET /managers/store/orders/{id}/view
     *
     * @return array<string, mixed>
     */
    public function find(int|string $id, ?string $source = null): array
    {
        return $this->client->get(
            'managers/store/orders/'.rawurlencode((string) $id).'/view',
            $source !== null ? ['source' => $source] : [],
        );
    }

    /**
     * POST /managers/store/orders/{id}/change-order-status (scope orders.read_write)
     *
     * Zid's docs: inventory_address_id is required when the status is "ready".
     * Other documented fields: tracking_number, tracking_url, waybill_url,
     * comment, inventory_location_id, marketplace_cancellation_reason, params.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public function changeStatus(int|string $id, string $status, array $extra = []): array
    {
        return $this->client->post(
            'managers/store/orders/'.rawurlencode((string) $id).'/change-order-status',
            ['order_status' => $status] + $extra,
        );
    }
}

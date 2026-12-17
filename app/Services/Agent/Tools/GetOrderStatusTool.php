<?php

namespace App\Services\Agent\Tools;

use App\Contracts\Tool;
use App\Models\Order;

/**
 * Looks up an order's status. The authenticated user id comes from $context,
 * which is resolved server-side from the request's auth session — never
 * from the model's tool-call arguments. Even if the model is tricked (or
 * hallucinates) into requesting another user's order id, the query below
 * filters on both id AND the trusted user_id, so it is structurally
 * impossible to read another user's order through this tool.
 */
class GetOrderStatusTool implements Tool
{
    public function name(): string
    {
        return 'get_order_status';
    }

    public function description(): string
    {
        return "Look up the status of one of the current user's own orders by order reference.";
    }

    public function parameters(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'order_reference' => [
                    'type' => 'string',
                    'description' => 'The order reference, e.g. "ORD-1001".',
                ],
            ],
            'required' => ['order_reference'],
        ];
    }

    public function execute(array $arguments, array $context): array
    {
        $userId = $context['user_id'] ?? null;

        if (! $userId) {
            return ['found' => false, 'error' => 'No authenticated user in context.'];
        }

        $order = Order::query()
            ->where('reference', (string) $arguments['order_reference'])
            ->where('user_id', $userId)
            ->first();

        if (! $order) {
            return ['found' => false, 'error' => 'No order with that reference was found for this account.'];
        }

        return [
            'found' => true,
            'reference' => $order->reference,
            'status' => $order->status,
            'total' => number_format($order->total_cents / 100, 2),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use PDO;

/**
 * Development demo data: 10 categories, 50 customers, 100 products, 200 orders with lines.
 *
 * Design rules:
 * - foreign key checks stay ON; tables are emptied child -> parent, so integrity errors surface
 * - real generated IDs are used (lastInsertId / SELECT), never assumed to start at 1
 * - admin accounts are kept, so seeding never locks you out of /admin
 * - order lines use the product's real price; order totals are computed before insert
 * - everything runs in one transaction: either all data is replaced or nothing changes
 */
final class DemoSeeder
{
    public const int CUSTOMERS = 50;
    public const int PRODUCTS = 100;
    public const int ORDERS = 200;

    private const array CATEGORIES = [
        'Electronics', 'Clothing', 'Home & Kitchen', 'Books', 'Sports',
        'Toys', 'Beauty', 'Automotive', 'Health', 'Grocery',
    ];

    private const array STATUSES = ['pending', 'paid', 'shipped', 'delivered', 'cancelled'];

    /** Dev-only shared customer passphrase (never use outside local/test). */
    private const string CUSTOMER_PASSPHRASE = 'Customer-Demo-2026!';

    public function __construct(private readonly PDO $pdo, private readonly object $hasher)
    {
    }

    /**
     * @return array{categories: int, customers: int, products: int, orders: int, lines: int}
     */
    public function run(): array
    {
        $this->pdo->beginTransaction();

        try {
            $this->clear();
            $categoryIds = $this->seedCategories();
            $customerIds = $this->seedCustomers();
            $products = $this->seedProducts($categoryIds);
            $lines = $this->seedOrders($customerIds, $products);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        return [
            'categories' => \count($categoryIds),
            'customers' => \count($customerIds),
            'products' => \count($products),
            'orders' => self::ORDERS,
            'lines' => $lines,
        ];
    }

    /** Child tables first so foreign keys never block; admins are preserved. */
    private function clear(): void
    {
        $this->pdo->exec('DELETE FROM order_detail');
        $this->pdo->exec('DELETE FROM order_master');
        $this->pdo->exec('DELETE FROM product_master');
        $this->pdo->exec('DELETE FROM category_master');
        $this->pdo->exec("DELETE FROM user_master WHERE user_master_role = 'customer'");
    }

    /**
     * @return list<int>
     */
    private function seedCategories(): array
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO category_master (category_master_name, category_master_slug) VALUES (?, ?)',
        );

        $ids = [];
        foreach (self::CATEGORIES as $name) {
            $stmt->execute([$name, $this->slug($name)]);
            $ids[] = (int) $this->pdo->lastInsertId();
        }

        return $ids;
    }

    /**
     * One multi-row INSERT, then the real IDs are read back.
     *
     * @return list<int>
     */
    private function seedCustomers(): array
    {
        $hash = $this->hasher->hash(self::CUSTOMER_PASSPHRASE);
        $rows = [];
        $params = [];

        for ($i = 1; $i <= self::CUSTOMERS; $i++) {
            $rows[] = "(?, ?, ?, 'customer', 'Y', 'Y')";
            \array_push($params, 'Customer User ' . $i, 'customer' . $i . '@example.com', $hash);
        }

        $this->pdo->prepare(
            'INSERT INTO user_master (user_master_name, user_master_email, user_master_password,'
            . ' user_master_role, user_master_is_active, user_master_is_verified) VALUES ' . \implode(',', $rows),
        )->execute($params);

        return \array_map(
            \intval(...),
            $this->pdo
                ->query("SELECT user_master_id FROM user_master WHERE user_master_role = 'customer'")
                ->fetchAll(PDO::FETCH_COLUMN),
        );
    }

    /**
     * @param list<int> $categoryIds
     *
     * @return list<array{id: int, price: int}>
     */
    private function seedProducts(array $categoryIds): array
    {
        $rows = [];
        $params = [];

        for ($i = 1; $i <= self::PRODUCTS; $i++) {
            $rows[] = '(?, ?, ?, ?, ?, ?, ?)';
            \array_push(
                $params,
                $categoryIds[\array_rand($categoryIds)],
                'Product Item Model ' . $i,
                'product-item-model-' . $i,
                'This is a detailed description for product item model ' . $i . '.',
                \random_int(49_900, 250_000),
                \random_int(10, 200),
                $i <= 10 ? 'Y' : 'N',
            );
        }

        $this->pdo->prepare(
            'INSERT INTO product_master (product_master_category_id, product_master_name, product_master_slug,'
            . ' product_master_description, product_master_price, product_master_stock, product_master_is_featured)'
            . ' VALUES ' . \implode(',', $rows),
        )->execute($params);

        return \array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'price' => (int) $row['price']],
            $this->pdo
                ->query('SELECT product_master_id AS id, product_master_price AS price FROM product_master')
                ->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    /**
     * Lines are generated first, so the order total is correct at insert time (no UPDATE pass),
     * and each order's lines go in as one multi-row INSERT.
     *
     * @param list<int> $customerIds
     * @param list<array{id: int, price: int}> $products
     */
    private function seedOrders(array $customerIds, array $products): int
    {
        $orderStmt = $this->pdo->prepare(
            'INSERT INTO order_master (order_master_user_id, order_master_total, order_master_status) VALUES (?, ?, ?)',
        );
        $lineCount = 0;

        for ($n = 0; $n < self::ORDERS; $n++) {
            $lines = $this->randomLines($products);
            $total = \array_sum(\array_map(static fn (array $l): int => $l['qty'] * $l['price'], $lines));

            $orderStmt->execute([
                $customerIds[\array_rand($customerIds)],
                $total,
                self::STATUSES[\array_rand(self::STATUSES)],
            ]);
            $this->insertLines((int) $this->pdo->lastInsertId(), $lines);
            $lineCount += \count($lines);
        }

        return $lineCount;
    }

    /**
     * 1-4 distinct products per order, each at its current price.
     *
     * @param list<array{id: int, price: int}> $products
     *
     * @return list<array{product: int, qty: int, price: int}>
     */
    private function randomLines(array $products): array
    {
        $picked = (array) \array_rand($products, \random_int(1, 4));

        return \array_map(
            static fn (int $key): array => [
                'product' => $products[$key]['id'],
                'qty' => \random_int(1, 10),
                'price' => $products[$key]['price'],
            ],
            \array_values($picked),
        );
    }

    /**
     * @param list<array{product: int, qty: int, price: int}> $lines
     */
    private function insertLines(int $orderId, array $lines): void
    {
        $params = [];
        foreach ($lines as $line) {
            \array_push($params, $orderId, $line['product'], $line['qty'], $line['price']);
        }

        $this->pdo->prepare(
            'INSERT INTO order_detail (order_detail_order_id, order_detail_product_id, order_detail_quantity,'
            . ' order_detail_price) VALUES ' . \implode(',', \array_fill(0, \count($lines), '(?, ?, ?, ?)')),
        )->execute($params);
    }

    /** "Home & Kitchen" -> "home-kitchen" */
    private function slug(string $text): string
    {
        return \trim((string) \preg_replace('/[^a-z0-9]+/', '-', \mb_strtolower($text)), '-');
    }
}

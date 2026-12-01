<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use PDO;

/** Customers (user_master, role = customer). Aliases map to the User model's id/name/email/created_at. */
final class UserRepository implements UserRepositoryInterface
{
    private const string SELECT = 'SELECT user_master_id AS id, user_master_name AS name,'
        . ' user_master_email AS email, user_master_created_at AS created_at FROM user_master'
        . " WHERE user_master_role = 'customer' AND user_master_is_deleted = 'N'";

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function all(): array
    {
        $rows = $this->pdo->query(self::SELECT . ' ORDER BY user_master_id DESC LIMIT 100')->fetchAll();

        return \array_map(User::fromRow(...), $rows);
    }

    public function findByEmail(string $email): ?User
    {
        // Email is unique across the whole table, so check every role
        $stmt = $this->pdo->prepare(
            'SELECT user_master_id AS id, user_master_name AS name, user_master_email AS email,'
            . ' user_master_created_at AS created_at FROM user_master WHERE user_master_email = :email LIMIT 1',
        );
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();

        return \is_array($row) ? User::fromRow($row) : null;
    }

    public function create(string $name, string $email): User
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO user_master (user_master_name, user_master_email, user_master_role) VALUES (:name, :email, 'customer')",
        );
        $stmt->execute(['name' => $name, 'email' => $email]);

        return new User((int) $this->pdo->lastInsertId(), $name, $email);
    }
}

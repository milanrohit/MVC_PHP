<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use PDO;

final class UserRepository implements UserRepositoryInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function all(): array
    {
        $sql = 'SELECT user_master_id AS id, user_master_name AS name, '
            . 'user_master_email AS email, user_master_created_at AS created_at '
            . "FROM user_master WHERE user_master_is_deleted = 'N' "
            . 'ORDER BY user_master_id DESC';
        $rows = $this->pdo->query($sql)->fetchAll();

        return array_map([User::class, 'fromRow'], $rows);
    }

    public function findByEmail(string $email): ?User
    {
        $sql = 'SELECT user_master_id AS id, user_master_name AS name, '
            . 'user_master_email AS email, user_master_created_at AS created_at '
            . 'FROM user_master '
            . "WHERE user_master_email = :email AND user_master_is_deleted = 'N' "
            . 'LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();

        return $row ? User::fromRow($row) : null;
    }

    public function create(string $name, string $email): User
    {
        $sql = 'INSERT INTO user_master '
            . '(user_master_name, user_master_email) '
            . 'VALUES (:name, :email)';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['name' => $name, 'email' => $email]);

        return new User((int) $this->pdo->lastInsertId(), $name, $email);
    }
}

<?php

class Category
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Lấy danh sách danh mục đang hiển thị cho menu và bộ lọc Client
     */
    public function getVisible(): array
    {
        $sql = "SELECT
                    category_id AS id,
                    category_name AS name,
                    slug,
                    description
                FROM categories
                WHERE is_visible = 1
                ORDER BY category_id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Tìm danh mục đang hiển thị theo slug
     */
    public function findBySlug(string $slug): ?array
    {
        $sql = "SELECT
                    category_id AS id,
                    category_name AS name,
                    slug,
                    description
                FROM categories
                WHERE slug = :slug
                  AND is_visible = 1
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Tìm danh mục đang hiển thị theo ID
     */
    public function findById(int $id): ?array
    {
        $sql = "SELECT
                    category_id AS id,
                    category_name AS name,
                    slug,
                    description
                FROM categories
                WHERE category_id = :id
                  AND is_visible = 1
                LIMIT 1";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }
}

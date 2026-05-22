<?php

require_once __DIR__ . '/../config/database.php';

function query(string $sql, array $params = []): PDOStatement
{
    $stmt = getDb()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function queryOne(string $sql, array $params = []): ?array
{
    $row = query($sql, $params)->fetch();
    return $row ?: null;
}

function queryAll(string $sql, array $params = []): array
{
    return query($sql, $params)->fetchAll();
}

function insert(string $table, array $data): string
{
    $cols = implode(', ', array_keys($data));
    $placeholders = implode(', ', array_map(fn($k) => ':' . $k, array_keys($data)));
    $sql = "INSERT INTO {$table} ({$cols}) VALUES ({$placeholders})";
    query($sql, $data);
    return getDb()->lastInsertId();
}

function update(string $table, array $data, string $where, array $whereParams = []): int
{
    $set = implode(', ', array_map(fn($k) => "{$k} = :set_{$k}", array_keys($data)));
    $sql = "UPDATE {$table} SET {$set} WHERE {$where}";

    $params = [];
    foreach ($data as $k => $v) {
        $params["set_{$k}"] = $v;
    }
    $params = array_merge($params, $whereParams);

    return query($sql, $params)->rowCount();
}

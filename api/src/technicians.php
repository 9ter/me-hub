<?php
declare(strict_types=1);

function technician_list(array $q = []): array
{
    $sql = 'SELECT * FROM technicians';
    if (!empty($q['active'])) {
        $sql .= ' WHERE is_active = 1';
    }
    return db()->query($sql . ' ORDER BY is_active DESC, name')->fetchAll();
}

function technician_save(?int $id, array $body): array
{
    $in = new Input($body);
    $data = [
        'name' => $in->str('name', 150, true, 'ชื่อช่าง'),
        'position' => $in->str('position', 100),
        'phone' => $in->str('phone', 30),
        'is_active' => $in->bool('is_active', true) ? 1 : 0,
    ];
    $in->check();
    try {
        if ($id === null) {
            db()->prepare('INSERT INTO technicians (name, position, phone, is_active) VALUES (?, ?, ?, ?)')->execute(array_values($data));
        } else {
            $stmt = db()->prepare('UPDATE technicians SET name = ?, position = ?, phone = ?, is_active = ? WHERE id = ?');
            $stmt->execute([...array_values($data), $id]);
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            fail('มีชื่อช่างนี้อยู่แล้ว', 422, ['name' => 'มีชื่อช่างนี้อยู่แล้ว']);
        }
        throw $e;
    }
    return technician_list();
}

function technician_delete(int $id): array
{
    db()->prepare('DELETE FROM technicians WHERE id = ?')->execute([$id]);
    return technician_list();
}

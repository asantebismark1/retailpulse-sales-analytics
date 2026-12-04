<?php
class CompanySetting
{
    public static function get(): array
    {
        $row = Database::pdo()->query('SELECT * FROM company_settings ORDER BY id LIMIT 1')->fetch();
        return $row ?: ['company_name' => 'My Company', 'currency' => 'GHS', 'logo' => null, 'address' => null, 'phone' => null, 'email' => null];
    }

    public static function update(array $d): bool
    {
        $existing = Database::pdo()->query('SELECT id FROM company_settings ORDER BY id LIMIT 1')->fetch();
        if ($existing) {
            $stmt = Database::pdo()->prepare(
                'UPDATE company_settings SET company_name=?, logo=?, currency=?, address=?, phone=?, email=? WHERE id=?'
            );
            return $stmt->execute([$d['company_name'], $d['logo'], $d['currency'], $d['address'], $d['phone'], $d['email'], $existing['id']]);
        }
        $stmt = Database::pdo()->prepare(
            'INSERT INTO company_settings (company_name, logo, currency, address, phone, email) VALUES (?, ?, ?, ?, ?, ?)'
        );
        return $stmt->execute([$d['company_name'], $d['logo'], $d['currency'], $d['address'], $d['phone'], $d['email']]);
    }
}

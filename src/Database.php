<?php
declare(strict_types=1);

namespace FixMobile;

use PDO;

final class Database
{
    public static function connect(Config $config): PDO
    {
        $config->assertSafeDatabase();
        $user = $config->get('DB_USER', '');
        $pass = $config->get('DB_PASS', '');
        return new PDO($config->get('DB_DSN'), $user === '' ? null : $user, $pass === '' ? null : $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}

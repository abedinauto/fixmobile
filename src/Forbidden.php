<?php
declare(strict_types=1);

namespace FixMobile;

final class Forbidden extends \RuntimeException
{
    public function __construct(string $permission)
    {
        parent::__construct("Tiada kebenaran: {$permission}");
    }
}

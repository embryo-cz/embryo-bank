<?php

declare(strict_types=1);

namespace Embryo\Bank\Model;

/**
 * How the bank took a batch of payment orders (Fio's "status"): ok and
 * warning were accepted and wait for authorization in internet banking;
 * error and fatal were refused whole.
 */
enum ImportStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Error = 'error';
    case Fatal = 'fatal';

    public function accepted(): bool
    {
        return $this === self::Ok || $this === self::Warning;
    }
}

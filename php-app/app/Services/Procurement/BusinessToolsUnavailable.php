<?php

namespace App\Services\Procurement;

use RuntimeException;

class BusinessToolsUnavailable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Procurement business tools are temporarily unavailable.');
    }
}

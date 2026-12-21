<?php

namespace App\Domain\Grades\Exceptions;

use RuntimeException;

class PublishedGradeIsLocked extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Une note publiée ne se modifie que par une rectification tracée.');
    }
}

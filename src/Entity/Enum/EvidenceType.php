<?php

namespace App\Entity\Enum;

enum EvidenceType: string
{
    case IP = 'IP';
    case HASH = 'HASH';
    case URL = 'URL';
    case FILE = 'FILE';
    case LOG = 'LOG';
}

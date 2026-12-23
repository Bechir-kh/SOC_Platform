<?php

namespace App\Entity\Enum;

enum IncidentStatus: string
{
    case OPEN = 'OPEN';
    case INVESTIGATING = 'INVESTIGATING';
    case RESOLVED = 'RESOLVED';
    case CLOSED = 'CLOSED';
}

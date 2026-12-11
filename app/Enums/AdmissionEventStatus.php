<?php

namespace App\Enums;

enum AdmissionEventStatus: string
{
    case Open = 'open';
    case Upcoming = 'upcoming';
    case Closed = 'closed';
    case Live = 'live';
}

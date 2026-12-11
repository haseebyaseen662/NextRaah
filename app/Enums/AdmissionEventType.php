<?php

namespace App\Enums;

enum AdmissionEventType: string
{
    case RegistrationOpen = 'registration_open';
    case RegistrationDeadline = 'registration_deadline';
    case EntryTest = 'entry_test';
    case MeritList = 'merit_list';
    case Other = 'other';
}

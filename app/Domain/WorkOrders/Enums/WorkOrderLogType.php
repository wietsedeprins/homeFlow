<?php

namespace App\Domain\WorkOrders\Enums;

enum WorkOrderLogType: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Assigned = 'assigned';
    case Unassigned = 'unassigned';
    case Status = 'status';
    case Note = 'note';
    case Document = 'document';
}

<?php

return [
    'title' => 'Warehouses',
    'create_warehouse' => 'Create warehouse',
    'name' => 'Name',
    'branch' => 'Branch',
    'type' => 'Type',
    'status' => 'Status',
    'archive' => 'Archive',
    'reactivate' => 'Reactivate',
    'branch_foreign' => 'The branch does not belong to this business.',
    'branch_immutable' => 'A warehouse branch cannot change once set.',
    'warehouse_foreign' => 'The warehouse does not belong to this business.',
    'type_unknown' => 'Unknown warehouse type.',
    'supplier_required' => 'A consignment warehouse needs one supplier — the owner of the stock.',
    'supplier_foreign' => 'The supplier does not belong to this business.',
    'supplier_not_allowed' => 'A supplier is set on consignment warehouses only.',
    'status_unknown' => 'Unknown warehouse status.',
    'status_redundant' => 'The warehouse is already in this status.',
    'types' => [
        'sellable' => 'Sellable',
        'quarantine' => 'Quarantine / defective',
        'damaged' => 'Damaged',
        'in_transit' => 'In-transit',
    ],
    'statuses' => [
        'active' => 'Active',
        'archived' => 'Archived',
    ],
];

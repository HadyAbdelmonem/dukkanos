<?php

return [
    'title' => 'المخازن',
    'create_warehouse' => 'إنشاء مخزن',
    'name' => 'الاسم',
    'branch' => 'الفرع',
    'type' => 'النوع',
    'status' => 'الحالة',
    'archive' => 'أرشفة',
    'reactivate' => 'إعادة تفعيل',
    'branch_foreign' => 'الفرع لا ينتمي إلى هذا النشاط.',
    'branch_immutable' => 'لا يمكن تغيير فرع المخزن بعد إنشائه.',
    'warehouse_foreign' => 'المخزن لا ينتمي إلى هذا النشاط.',
    'type_unknown' => 'نوع المخزن غير معروف.',
    'supplier_required' => 'مخزن الأمانة يحتاج مورّدًا واحدًا هو صاحب البضاعة.',
    'supplier_foreign' => 'المورّد لا ينتمي إلى هذا النشاط.',
    'supplier_not_allowed' => 'المورّد يُحدَّد لمخزن الأمانة فقط.',
    'status_unknown' => 'حالة المخزن غير معروفة.',
    'status_redundant' => 'المخزن في هذه الحالة بالفعل.',
    'types' => [
        'sellable' => 'قابل للبيع',
        'quarantine' => 'حجر صحي / معيب',
        'damaged' => 'تالف',
        'in_transit' => 'قيد النقل',
    ],
    'statuses' => [
        'active' => 'نشط',
        'archived' => 'مؤرشف',
    ],
];

<?php

declare(strict_types=1);

return [
    'created' => 'تم إنشاء الدور.',
    'updated' => 'تم تحديث الدور.',
    'deleted' => 'تم حذف الدور.',
    'cannot_rename_template' => 'لا يمكن إعادة تسمية دور قالب.',
    'cannot_delete_template' => 'لا يمكن حذف دور قالب. الأدوار القالبية الخمسة دائمة.',
    'roles' => 'الأدوار',
    'no_roles' => 'لا توجد أدوار بعد.',
    'create_role' => 'إنشاء دور مخصص',
    'edit_role' => 'تعديل الدور',
    'template' => 'قالب',
    'custom' => 'مخصص',
    'name' => 'الاسم',
    'permissions_title' => 'الصلاحيات',
    'delete' => 'حذف',
    'delete_confirm' => 'سيُحذف الدور وستُلغى تعييناته للأعضاء. لا يمكن التراجع عن هذا الإجراء.',
    'template_note' => 'يمكن تعديل صلاحيات دور القالب، لكن لا يمكن إعادة تسميته أو حذفه.',
    'permission_count' => 'عدد الصلاحيات',
    'select_all' => 'تحديد الكل',
    'clear_all' => 'إلغاء التحديد',
    'search_permissions' => 'ابحث عن صلاحية…',
    'selected_count' => 'صلاحية مختارة',
    'all_permissions' => 'كل الصلاحيات',
    'no_permissions' => 'لا توجد صلاحيات',
    'roles_intro' => 'كل دور يحدد ما يراه العضو وما يستطيع فعله في السيستم، والصلاحيات مقسمة بنفس مجموعات الشريط الجانبي.',
    'search_roles' => 'ابحث عن دور…',
    'all_roles' => 'كل الأدوار',
    'member_count' => 'عدد الأعضاء',
    'no_matching_roles' => 'لا توجد أدوار مطابقة للبحث أو النوع.',
    'templates' => [
        'owner' => 'المالك',
        'manager' => 'المدير',
        'cashier' => 'الكاشير',
        'accountant' => 'المحاسب',
        'warehouse' => 'أمين المخزن',
        'custom' => 'دور مخصص',
    ],
    'groups' => [
        'dashboard' => 'لوحة التحكم',
        'sales' => 'المبيعات',
        'purchasing' => 'المشتريات',
        'inventory' => 'المخزون',
        'catalog' => 'الكتالوج',
        'parties' => 'العملاء والموردون',
        'finance' => 'المالية والخزينة',
        'accounting' => 'المحاسبة',
        'tax' => 'الضرائب',
        'reports' => 'التقارير',
        'projects' => 'المشاريع',
        'settings' => 'الإعدادات',
    ],
    // Permission labels, keyed by the catalog permission name
    // (nested by its dot segments), grouped in the UI by the
    // sidebar groups above. Every catalog permission must
    // have a label here (asserted by RoleTest).
    'permissions' => [
        'dashboard' => [
            'view' => 'عرض لوحة التحكم',
        ],
        'alerts' => [
            'view' => 'عرض التنبيهات',
            'manage' => 'إدارة قواعد التنبيهات',
        ],
        'digest' => [
            'view' => 'عرض ملخص المالك',
            'manage' => 'إدارة ملخص المالك',
        ],
        'sales' => [
            'view' => 'عرض فواتير وعروض وأوامر المبيعات',
            'manage' => 'إنشاء وتعديل وترحيل فواتير المبيعات',
            'approve_price' => 'اعتماد سعر أو خصم فوق الحد',
            'approve_credit' => 'اعتماد بيع آجل فوق حد الائتمان',
            'edit_price' => 'تعديل سعر وحدة البيع',
            'cancel_order' => 'إلغاء أمر بيع',
            'cancel_invoice' => 'إلغاء فاتورة بيع مرحّلة',
            'return_unlinked' => 'إنشاء مرتجع بيع بدون فاتورة',
            'view_profit' => 'عرض ربح وتكلفة المبيعات',
            'view_warranty' => 'عرض الضمانات',
            'manage_warranty' => 'إدارة الضمانات والمطالبات',
        ],
        'collections' => [
            'view' => 'عرض التحصيلات',
            'manage' => 'إدارة متابعة التحصيل',
        ],
        'installments' => [
            'manage' => 'إدارة خطط الأقساط',
        ],
        'purchase' => [
            'view' => 'عرض فواتير واستلامات المشتريات',
            'manage' => 'إنشاء وتعديل وترحيل فواتير المشتريات',
        ],
        'landed_cost' => [
            'manage' => 'إدارة التكلفة الإضافية على المشتريات',
        ],
        'consignment' => [
            'manage' => 'إدارة بضاعة الأمانة',
        ],
        'warehouse' => [
            'view' => 'عرض المخازن',
            'manage' => 'إدارة المخازن',
        ],
        'stock' => [
            'view' => 'عرض أرصدة وحركات المخزون',
            'manage' => 'تسجيل وعكس حركات المخزون',
        ],
        'catalog' => [
            'view' => 'عرض الكتالوج (المنتجات والتصنيفات والماركات)',
            'import' => 'استيراد المنتجات',
            'export' => 'تصدير الكتالوج',
            'print_labels' => 'طباعة ملصقات الباركود',
            'scale_manage' => 'إدارة إعدادات باركود الميزان',
            'cable_manage' => 'إدارة بكرات الكابلات',
        ],
        'product' => [
            'view' => 'عرض المنتجات',
            'create' => 'إنشاء منتجات',
            'update' => 'تعديل المنتجات',
            'archive' => 'أرشفة المنتجات',
        ],
        'category' => [
            'manage' => 'إدارة التصنيفات',
        ],
        'brand' => [
            'manage' => 'إدارة الماركات',
        ],
        'unit' => [
            'manage' => 'إدارة الوحدات',
        ],
        'price_list' => [
            'manage' => 'إدارة قوائم الأسعار',
        ],
        'price' => [
            'manage' => 'ضبط أسعار المنتجات',
            'bulk_update' => 'تحديث الأسعار الجماعي',
        ],
        'price_history' => [
            'view' => 'عرض تاريخ الأسعار',
        ],
        'parties' => [
            'manage' => 'إدارة العملاء والموردين',
            'export_customer_data' => 'تصدير بيانات عميل عند الطلب',
            'anonymize_customer' => 'إخفاء هوية عميل عند الطلب',
        ],
        'cash_account' => [
            'view' => 'عرض الحسابات النقدية',
            'view_balances' => 'عرض أرصدة الحسابات النقدية',
            'view_ledger' => 'عرض كشف حركة الحساب النقدي',
            'create_receipt' => 'إنشاء سند قبض في حساب نقدي',
            'create_payment' => 'إنشاء سند صرف من حساب نقدي',
            'transfer' => 'التحويل بين الحسابات النقدية',
            'approve_transfer' => 'اعتماد التحويلات النقدية',
            'reverse_payment' => 'عكس سندات الصرف',
            'reverse_transfer' => 'عكس التحويلات الداخلية',
            'reconcile' => 'تسوية الحسابات النقدية',
            'export_statement' => 'تصدير كشف الحساب النقدي',
            'manage' => 'إدارة الحسابات النقدية',
        ],
        'cash_session' => [
            'manage' => 'فتح وإغلاق وتسليم جلسات الكاش',
        ],
        'expenses' => [
            'view' => 'عرض المصروفات',
            'manage' => 'إدارة المصروفات والمصروفات المتكررة',
        ],
        'owner_transactions' => [
            'view' => 'عرض معاملات المالك',
            'manage' => 'تسجيل وعكس معاملات المالك',
        ],
        'cheques' => [
            'view' => 'عرض الشيكات',
            'manage' => 'إدارة الشيكات',
        ],
        'custody' => [
            'view' => 'عرض العهد والسلف',
            'manage' => 'إدارة العهد والسلف',
        ],
        'day_close' => [
            'view' => 'عرض إغلاق اليوم',
            'lock' => 'إنشاء وقفل إغلاق اليوم',
            'post_backdated' => 'الترحيل بتاريخ سابق في يوم مقفول',
        ],
        'bank_statement' => [
            'manage' => 'استيراد ومطابقة كشوف البنك والمحافظ',
        ],
        'payment_method' => [
            'edit_settings' => 'تعديل إعدادات طرق الدفع',
        ],
        'fx' => [
            'manage' => 'إدارة العملات وأسعار الصرف',
        ],
        'accounting' => [
            'manage' => 'إدارة شجرة الحسابات والمحاسبة',
        ],
        'fixed_assets' => [
            'view' => 'عرض الأصول الثابتة',
            'manage' => 'إدارة الأصول الثابتة والإهلاك',
        ],
        'tax' => [
            'manage' => 'إدارة معدلات الضريبة وإعدادات ضريبة القيمة المضافة',
        ],
        'reports' => [
            'view' => 'عرض التقارير',
        ],
        'projects' => [
            'manage' => 'إدارة المشاريع وحصر الكميات',
        ],
        'business' => [
            'view' => 'عرض بيانات النشاط والفروع',
            'update' => 'تعديل بيانات النشاط',
            'archive' => 'أرشفة النشاط',
            'settings' => [
                'view' => 'عرض إعدادات النشاط',
                'update' => 'تعديل إعدادات النشاط',
            ],
        ],
        'branch' => [
            'view' => 'عرض الفروع',
            'create' => 'إنشاء فرع',
            'update' => 'تعديل الفروع',
            'archive' => 'أرشفة الفروع',
            'settings' => [
                'set' => 'ضبط إعدادات الفرع',
            ],
        ],
        'members' => [
            'view' => 'عرض الأعضاء',
            'invite' => 'دعوة أعضاء',
            'manage' => 'إدارة الأعضاء (إيقاف وإعادة تفعيل وإزالة)',
        ],
        'roles' => [
            'view' => 'عرض الأدوار والصلاحيات',
            'manage' => 'إنشاء وتعديل وحذف الأدوار المخصصة',
        ],
        'audit' => [
            'view' => 'عرض سجل التدقيق',
        ],
        'attachments' => [
            'view' => 'عرض وتنزيل المرفقات',
            'upload' => 'رفع المرفقات',
            'delete' => 'حذف المرفقات',
        ],
        'backup' => [
            'view' => 'عرض النسخ الاحتياطي',
            'manage' => 'تشغيل وإدارة النسخ الاحتياطي',
        ],
        'support' => [
            'report' => 'إرسال بلاغ دعم',
            'manage' => 'إدارة قائمة الدعم',
        ],
    ],
];

<?php

declare(strict_types=1);

return [
    'title' => 'قواعد الاعتماد',
    'rules_updated' => 'تم حفظ قواعد الاعتماد.',
    'action' => 'الإجراء',
    'actions' => [
        'cash_transfer' => 'تحويل نقدي بين الحسابات',
        'cash_payout' => 'صرف نقدي كبير',
        'payment_reversal' => 'عكس دفعة',
        'stock_transfer' => 'تحويل مخزون بين المخازن',
        'purchase_order' => 'أمر شراء',
        'adjustment' => 'تسوية',
    ],
    'threshold_amount' => 'حد الاعتماد (اتركه فارغاً للاعتماد دائماً)',
    'maker_checker' => 'المعتمد يجب أن يكون غير المنشئ',
    'enabled' => 'مفعّلة',
    'save' => 'حفظ',
    'already_decided' => 'تم البت في هذا الطلب من قبل.',
    'reason_required' => 'السبب مطلوب.',
    'invalid_decision' => 'قرار غير صحيح.',
    'not_authorized' => 'لا تملك صلاحية الاعتماد على هذا الإجراء.',
    'self_approval' => 'لا يمكنك اعتماد إجراء أنشأته بنفسك عندما تكون قاعدة صانع-مراجع مفعّلة.',
    'no_rules' => 'لا توجد قواعد اعتماد بعد.',
];

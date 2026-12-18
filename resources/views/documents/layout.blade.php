{{-- Shared printed-document layout (18 Dec 2026) — the approved
     "كلاسيكي مؤسسي" design, rebuilt with tables so mPDF renders it the
     same way a browser does (mPDF understands no flexbox and no grid).
     Every document extends this and fills the sections; the tax block
     appears only when config('documents.show_tax') is on. --}}
@php
    $showTax = (bool) config('documents.show_tax', false);
    $money = fn ($v) => number_format((float) $v, 2, '.', ',');
    $lang = app()->getLocale();

    // Arabic amount in words, for the band under the totals.
    $words = function (float $value): string {
        $ones = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة'];
        $teens = ['عشرة', 'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];
        $tens = ['', 'عشرة', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
        $hund = ['', 'مئة', 'مئتان', 'ثلاث مئة', 'أربع مئة', 'خمس مئة', 'ست مئة', 'سبع مئة', 'ثمان مئة', 'تسع مئة'];
        $u1000 = function (int $n) use ($ones, $teens, $tens, $hund): string {
            $out = [];
            $h = intdiv($n, 100);
            $r = $n % 100;
            if ($h) { $out[] = $hund[$h]; }
            if ($r) {
                if ($r < 10) { $out[] = $ones[$r]; }
                elseif ($r < 20) { $out[] = $teens[$r - 10]; }
                else {
                    $t = intdiv($r, 10); $o = $r % 10;
                    if ($o) { $out[] = $ones[$o]; }
                    $out[] = $tens[$t];
                }
            }
            return implode(' و', array_filter($out));
        };
        $pounds = (int) $value;
        $piastres = (int) round(($value - $pounds) * 100);
        $parts = [];
        if ($pounds >= 1000000) {
            $q = intdiv($pounds, 1000000);
            $pounds %= 1000000;
            $parts[] = $q === 1 ? 'مليون'
                : ($q === 2 ? 'مليونان'
                : ($q <= 10 ? $u1000($q).' ملايين' : $u1000($q).' مليونًا'));
        }
        if ($pounds >= 1000) {
            $q = intdiv($pounds, 1000);
            $pounds %= 1000;
            $parts[] = $q === 1 ? 'ألف'
                : ($q === 2 ? 'ألفان'
                : ($q <= 10 ? $u1000($q).' آلاف' : $u1000($q).' ألفًا'));
        }
        if ($pounds) { $parts[] = $u1000($pounds); }
        $text = 'فقط '.implode(' و', array_filter($parts)).' جنيه مصري';
        if ($piastres) { $text .= ' و'.$u1000($piastres).' قرشًا'; }
        return $text.' لا غير';
    };

    $sellerName = $business->name;
    $sellerPhone = $settings->support_contact_phone ?? null;
    $sellerCr = null; // no commercial-register column exists yet
    $totalForWords = $totalsForWords ?? 0;
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $lang === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8" />
<title>@yield('title') — {{ $sellerName }}</title>
<style>
    @page { size: A4; margin: 14mm 14mm 12mm; footer: html_pagefooter; }
    body { font-family: 'xbriyaz', 'IBM Plex Sans Arabic', Tahoma, sans-serif; color: #111; font-size: 9pt; }
    table { border-collapse: collapse; width: 100%; }
    .num { direction: ltr; text-align: left; }
    .lockup td { vertical-align: bottom; padding: 0; }
    
    .namecell { width: 58%; padding-left: 4mm; }
    .titlecell { width: 40%; text-align: left; }
    
    .shop { font-weight: bold; white-space: nowrap; overflow: hidden; }
    .tag { font-size: 8pt; color: #333; }
    .label { font-size: 8pt; color: #444; letter-spacing: 1pt; }
    .docno { font-size: 17pt; font-weight: bold; }
    .dates { font-size: 8pt; color: #444; }
    .rule { border-top: 0.8pt solid #111; }
    .parties { margin-top: 5mm; }
    .parties td { vertical-align: top; width: 50%; padding: 0 2mm; }
    .phead { font-size: 7.5pt; color: #555; font-weight: bold; letter-spacing: 0.6pt; }
    .pname { font-size: 10pt; font-weight: bold; }
    .pline { font-size: 8.5pt; color: #333; }
    .items { margin-top: 6mm; }
    .items th { background: #f2f2f2; font-size: 7.5pt; font-weight: bold; padding: 2mm; border-top: 0.8pt solid #111; border-bottom: 0.6pt solid #111; text-align: right; }
    .items td { font-size: 8.4pt; padding: 1.5mm 2mm; border-bottom: 0.4pt solid #dcdcdc; vertical-align: top; }
    .items .c { text-align: center; }
    .items .r { text-align: left; }
    .totals { width: 90mm; margin-top: 4mm; margin-left: auto; }
    .totals td { font-size: 9pt; padding: 1.4mm 0; }
    .totals .v { text-align: left; direction: ltr; }
    .totals .grand td { border-top: 0.8pt solid #111; font-size: 11.5pt; font-weight: bold; padding-top: 2mm; }
    .words { margin-top: 4mm; background: #f7f7f7; border-right: 1.4pt solid #111; padding: 2.4mm 3mm; font-size: 8.2pt; }
    .foot td { font-size: 7.5pt; color: #333; vertical-align: top; padding: 0 2mm; border-top: 0.4pt solid #cfcfcf; }
    .foot { margin-top: 6mm; }
    .no-print { margin-top: 6mm; text-align: center; }
    @media print { .no-print { display: none; } }
</style>
</head>
<body>

{{-- Repeating footer with the page number. mPDF only: a browser does not
     know <htmlpagefooter> and would paint this block at the top of the
     page, above the header. The screen gets a plain footer further down. --}}
@if ($pdf ?? false)
<htmlpagefooter name="pagefooter">
    <table class="foot"><tr>
        <td style="width:38%">{{ $sellerName }}<br></td>
        <td style="width:32%; text-align:center">@yield('title')</td>
        <td style="width:30%; text-align:left">شكرًا لتعاملكم معنا<br>{{ config('documents.platform_name') }}<br><span class="num">{{ config('documents.platform_phone') }}</span><br>صفحة {PAGENO} من {nbpg}</td>
    </tr></table>
</htmlpagefooter>
@endif

<table class="lockup"><tr>
    <td class="namecell">
        <div class="shop" style="font-size: {{ mb_strlen($sellerName) > 30 ? '10.5pt' : (mb_strlen($sellerName) > 22 ? '12pt' : '15pt') }}">{{ $sellerName }}</div>
        <div class="tag">{{ $settings->print_footer_text ?? '' }}</div>
        @if ($settings->address ?? null)
            <div class="tag">{{ $settings->address }}</div>
        @endif
        @if ($settings->commercial_register ?? null)
            <div class="tag">س.ت: <span class="num">{{ $settings->commercial_register }}</span></div>
        @endif
    </td>
    <td class="titlecell">
        <div class="label">@yield('title')</div>
        <div class="docno num">@yield('docno')</div>
        <div class="dates">@yield('dates')</div>
    </td>
</tr></table>
<div class="rule"></div>

<table class="parties"><tr>
    <td>
        <div class="phead">@yield('seller_label', 'المورد')</div>
        <div class="pname">{{ $sellerName }}</div>
        <div class="pline">{{ $sellerPhone ? "هاتف: ".$sellerPhone : "" }}</div>
    </td>
    <td>
        <div class="phead">@yield('party_label', 'العميل')</div>
        @yield('party')
    </td>
</tr></table>

<table class="items">
    <thead><tr>@yield('columns')</tr></thead>
    <tbody>@yield('rows')</tbody>
</table>

<table class="totals">
    @yield('totals')
    <tr class="grand"><td>@yield('grand_label', 'الإجمالي المستحق')</td><td class="v">{{ $money($totalForWords) }} ج.م</td></tr>
</table>

@if (! ($hideWords ?? false))
    <div class="words">{{ $words((float) $totalForWords) }}</div>
@endif

@yield('extra')

@unless ($pdf ?? false)
    <table class="foot"><tr>
        <td style="width:38%">{{ $sellerName }}</td>
        <td style="width:32%; text-align:center">@yield('title')</td>
        <td style="width:30%; text-align:left">شكرًا لتعاملكم معنا<br>{{ config('documents.platform_name') }}<br><span class="num">{{ config('documents.platform_phone') }}</span></td>
    </tr></table>
@endunless

@unless($pdf ?? false)
    <div class="no-print">
        <button type="button" onclick="window.print()">طباعة</button>
    </div>
@endunless
</body>
</html>

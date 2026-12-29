@php
    use App\Support\InvoiceCustomer;
    use App\Support\Money;
    use Carbon\CarbonImmutable;

    $soldAt = CarbonImmutable::parse($totals['sale']['sold_at']);
    $credit = $invoice->isCreditNote();
    $paid = $credit
        ? ['contanti' => 'Rimborsato in contanti', 'carta' => 'Rimborsato su carta', 'cambio' => 'Usato per il cambio']
        : ['contanti' => 'Pagato in contanti', 'carta' => 'Pagato con carta', 'cambio' => 'Coperto da un reso'];
@endphp
<!DOCTYPE html>
<html lang="it">
<head>
<meta charset="utf-8">
<title>{{ $invoice->title() }}</title>
{{-- Unica eccezione a Tailwind: le librerie PDF non lo supportano. --}}
<style>
    @page { margin: 16mm 16mm 28mm; }
    body { margin: 0; color: #111; font: 9.5pt 'DejaVu Sans'; line-height: 1.35; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 0; text-align: left; vertical-align: top; }
    td, div { word-wrap: break-word; }
    h1 { margin: 0 0 1mm; font-size: 17pt; }
    .small { color: #555; font-size: 8.5pt; }
    .right { text-align: right; white-space: nowrap; }
    .box { padding: 3mm; border: 0.7pt solid #999; }
    .gap { margin-top: 7mm; }
    .items { table-layout: fixed; }
    .items th { padding: 2mm 1.5mm; border-bottom: 1.2pt solid #111; font-size: 8.5pt; }
    .items td { padding: 2mm 1.5mm; border-bottom: 0.5pt solid #bbb; }
    .items tr, .together { page-break-inside: avoid; }
    .vat td, .vat th { padding: 1mm 1.5mm; font-size: 9pt; }
    .vat th { border-bottom: 0.7pt solid #111; }
    .foot { position: fixed; bottom: -22mm; left: 0; width: 178mm; height: 16mm; padding-top: 1.5mm; border-top: 0.5pt solid #bbb; color: #333; font-size: 8pt; }
    .notice { width: 118mm; }
</style>
</head>
<body>
<div class="foot"><div class="notice">{{ $company->notice }}</div></div>

<table>
    <tr>
        <td style="width: 60%">
            <div style="font-size: 13pt; font-weight: bold">{{ $company->name }}</div>
            <div>{{ $company->address }}, {{ $company->place() }}</div>
            <div>Partita IVA {{ $company->vat_number }}</div>
            <div>Codice fiscale {{ $company->tax_code }}</div>
            @if ($company->rea)<div>REA {{ $company->rea }}</div>@endif
            @if ($company->phone)<div>Tel. {{ $company->phone }}</div>@endif
            @if ($company->email)<div>{{ $company->email }}</div>@endif
        </td>
        <td class="right">
            <h1>{{ mb_strtoupper($invoice->type->title()) }}</h1>
            <div style="font-size: 12pt; font-weight: bold">n. {{ $invoice->label() }}</div>
            <div>del {{ $invoice->issued_at->format('d/m/Y') }}</div>
            @if ($credit)<div style="margin-top: 1mm">Relativa alla fattura n. {{ $totals['invoice']['label'] }}<br>del {{ CarbonImmutable::parse($totals['invoice']['issued_at'])->format('d/m/Y') }}</div>@endif
        </td>
    </tr>
</table>

<table class="gap">
    <tr>
        <td style="width: 45%"></td>
        <td class="box">
            <div class="small">Cliente</div>
            <div style="font-weight: bold">{{ $customer->fullName() }}</div>
            <div>{{ $customer->address }}, {{ $customer->place() }}</div>
            @if ($customer->vat_number)<div>Partita IVA {{ $customer->vat_number }}</div>@endif
            @if ($customer->tax_code)<div>Codice fiscale {{ $customer->tax_code }}</div>@endif
            @if ($customer->sdi_code !== InvoiceCustomer::NO_SDI_CODE)<div>Codice destinatario {{ $customer->sdi_code }}</div>@endif
            @if ($customer->pec)<div>PEC {{ $customer->pec }}</div>@endif
        </td>
    </tr>
</table>

<table class="items gap">
    <thead>
        <tr>
            <th style="width: 48%">Articolo</th>
            <th class="right" style="width: 11%">Quantità</th>
            <th class="right" style="width: 16%">Prezzo</th>
            <th class="right" style="width: 8%">IVA</th>
            <th class="right" style="width: 17%">Importo</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($invoice->lines_data as $line)
            <tr>
                <td>
                    <div style="font-weight: bold">{{ $line['brand'] }} {{ $line['name'] }}</div>
                    <div class="small">{{ $line['color'] }}, taglia {{ $line['size'] }}</div>
                    @isset($line['promotion'])<div class="small">Prezzo pieno {{ Money::format($line['list_price_cents']) }}, sconto {{ $line['promotion'] }} −{{ Money::format($line['list_price_cents'] - $line['unit_price_cents']) }}</div>@endisset
                </td>
                <td class="right">{{ $line['qty'] }}</td>
                <td class="right">{{ Money::format($line['unit_price_cents']) }}</td>
                <td class="right">{{ $line['vat_rate'] }}%</td>
                <td class="right">{{ Money::format($line['total_cents']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="together">
    <div class="small" style="margin: 1.5mm">Prezzi e importi IVA inclusa.</div>
    <table style="margin-top: 4mm">
        <tr>
            <td style="width: 58%; padding-right: 8mm">
                <table class="vat">
                    <tr><th>Aliquota</th><th class="right">Imponibile</th><th class="right">IVA</th><th class="right">Totale</th></tr>
                    @foreach ($totals['vat'] as $row)
                        <tr>
                            <td>{{ $row['rate'] }}%</td>
                            <td class="right">{{ Money::format($row['taxable_cents']) }}</td>
                            <td class="right">{{ Money::format($row['vat_cents']) }}</td>
                            <td class="right">{{ Money::format($row['total_cents']) }}</td>
                        </tr>
                    @endforeach
                    <tr style="font-weight: bold">
                        <td>Totale</td>
                        <td class="right">{{ Money::format(array_sum(array_column($totals['vat'], 'taxable_cents'))) }}</td>
                        <td class="right">{{ Money::format(array_sum(array_column($totals['vat'], 'vat_cents'))) }}</td>
                        <td class="right">{{ Money::format($totals['total_cents']) }}</td>
                    </tr>
                </table>
            </td>
            <td class="box">
                <table>
                    <tr style="font-weight: bold">
                        <td style="font-size: 12pt">{{ $credit ? 'Totale a credito' : 'Totale' }}</td>
                        <td class="right" style="font-size: 14pt">{{ Money::format($totals['total_cents']) }}</td>
                    </tr>
                    @foreach ($totals['payments'] as $payment)
                        <tr class="small">
                            <td>{{ $paid[$payment['method']] }}</td>
                            <td class="right">{{ Money::format($payment['amount_cents']) }}</td>
                        </tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>
    <table style="margin-top: 8mm">
        <tr>
            {{-- Attorno al QR restano bianchi almeno 4 moduli: li richiede lo standard. --}}
            <td style="width: {{ $qr['side'] + 5 }}mm"><img src="{{ $qr['src'] }}" style="width: {{ $qr['side'] }}mm; height: {{ $qr['side'] }}mm" alt=""></td>
            <td style="padding-top: 4mm">
                <div style="font-weight: bold">Vendita {{ $totals['sale']['code'] }}</div>
                <div class="small">del {{ $soldAt->format('d/m/Y') }}, {{ $soldAt->format('H:i') }}, {{ $totals['sale']['register'] }}</div>
                @if ($credit)<div class="small">Reso {{ $totals['return']['code'] }} del {{ CarbonImmutable::parse($totals['return']['returned_at'])->format('d/m/Y, H:i') }}</div>@endif
            </td>
        </tr>
    </table>
</div>
</body>
</html>

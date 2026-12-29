@use('App\Support\Money')
{{-- Niente intestazione di Laravel: porterebbe all'indirizzo interno dell'app. --}}
<x-mail::layout>
<x-slot:header>
<tr>
<td class="header">{{ $company->name }}</td>
</tr>
</x-slot:header>

Buongiorno,

in allegato trovi la fattura **{{ $invoice->label() }}** del {{ $invoice->issued_at->format('d/m/Y') }}, di **{{ Money::format($total) }}**.

Grazie per l'acquisto,<br>
{{ $company->name }}

<x-slot:footer>
<x-mail::footer>
{{ $company->notice }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>

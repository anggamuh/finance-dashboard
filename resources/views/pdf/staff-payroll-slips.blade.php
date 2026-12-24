<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><style>
@page{margin:16mm 10mm}body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#111}
table{border-collapse:collapse;width:100%}.slip{width:48%;vertical-align:top;padding:8px;border:1px solid #888}
.outer{margin-bottom:12px;page-break-inside:avoid}.slip h3{text-align:center;margin:8px 0}
.slip small{font-size:8px}.slip td{padding:3px}.total{border-top:1px solid #444;font-weight:bold}
</style></head><body>
@foreach($items->chunk(2) as $pair)
<table class="outer"><tr>
@foreach($pair as $item)
<td class="slip">
    <strong>SECOND STAR</strong><br>
    <small>Jl. Bojong Koneng, Rancamanyar, Baleendah<br>Kabupaten Bandung, Jawa Barat 40375</small>
    <h3>SLIP GAJI KARYAWAN</h3>
    <table>
        <tr><td>Nama</td><td>{{ $item->employee_name }}</td></tr>
        <tr><td>Bagian</td><td>{{ $item->department ?: '-' }}</td></tr>
        <tr><td>Periode</td><td>{{ $run->period_start }} - {{ $run->period_end }}</td></tr>
        <tr><td>Gaji Pokok</td><td style="text-align:right">Rp {{ number_format($item->regular_amount,0,',','.') }}</td></tr>
        <tr><td>Overtime / Lembur</td><td style="text-align:right">Rp {{ number_format($item->overtime_amount,0,',','.') }}</td></tr>
        <tr><td>Premi Karyawan</td><td style="text-align:right">Rp {{ number_format($item->premi_amount,0,',','.') }}</td></tr>
        <tr><td>Potongan</td><td style="text-align:right">Rp {{ number_format($item->deduction_amount,0,',','.') }}</td></tr>
        <tr class="total"><td>TOTAL GAJI DITERIMA</td><td style="text-align:right">Rp {{ number_format($item->net_amount,0,',','.') }}</td></tr>
    </table>
</td>
@endforeach
@if($pair->count()===1)<td style="width:48%"></td>@endif
</tr></table>
@endforeach
</body></html>

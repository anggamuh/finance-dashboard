<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><style>
@page{margin:15mm}body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#111}
h2{text-align:center}table{border-collapse:collapse;width:100%;margin-top:20px}
th,td{border:1px solid #555;padding:8px;text-align:left}th{background:#eee}
tfoot td{font-weight:bold}
</style></head><body>
<h2>TANDA TERIMA GAJI</h2>
<p>Periode {{ $run->period_start }} sampai {{ $run->period_end }}</p>
<table>
<thead><tr><th>No</th><th>Nama</th><th>Total Gaji</th><th>Bagian</th><th>Tanda Tangan</th></tr></thead>
<tbody>@foreach($items as $item)<tr>
<td>{{ $loop->iteration }}</td><td>{{ $item->employee_name }}</td>
<td>Rp {{ number_format($item->net_amount,0,',','.') }}</td>
<td>{{ $item->department ?: '-' }}</td><td style="height:28px"></td>
</tr>@endforeach</tbody>
<tfoot><tr><td colspan="2">TOTAL</td><td>Rp {{ number_format($run->net_total,0,',','.') }}</td><td colspan="2"></td></tr></tfoot>
</table>
</body></html>

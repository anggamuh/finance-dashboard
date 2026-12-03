<?php

use App\Services\ShopeeSettlementSummary;

function settlementText(): string
{
    return <<<'TXT'
Catatan Transaksi untuk 2026-11-01 sampai
2026-11-30
Subtotal Pesanan 900
Harga Produk 1000
Jumlah Pengembalian Dana −100
Subtotal Ongkos Kirim −10
Voucher & Subsidi 20
Biaya Platform −100
Biaya Gratis Ongkir XTRA −50
Biaya Layanan −20
Biaya Promosi −10
Biaya Lainnya −5
Pajak −5
Subtotal Biaya Layanan Tambahan 0
Total Penghasilan Rp720
Rincian Dana Dilepaskan
TXT;
}

it('extracts and validates the settlement summary', function () {
    $summary = (new ShopeeSettlementSummary())->parseText(settlementText());
    expect($summary['from'])->toBe('2026-11-01')
        ->and($summary['to'])->toBe('2026-11-30')
        ->and($summary['values']['income'])->toBe(720)
        ->and($summary['values']['refund'])->toBe(-100);
});

it('rejects inconsistent totals', function () {
    (new ShopeeSettlementSummary())->parseText(str_replace('Rp720', 'Rp721', settlementText()));
})->throws(InvalidArgumentException::class);

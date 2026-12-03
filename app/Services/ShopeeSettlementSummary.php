<?php

namespace App\Services;

use InvalidArgumentException;
use Smalot\PdfParser\Parser;

class ShopeeSettlementSummary
{
    public function parse(string $path): array
    {
        return $this->parseText((new Parser())->parseFile($path)->getText());
    }

    public function parseText(string $text): array
    {
        $text = str_replace(["−", "\u{00A0}"], ['-', ' '], $text);
        if (!preg_match('/Catatan Transaksi untuk\s+(\d{4}-\d{2}-\d{2})\s+sampai\s+(\d{4}-\d{2}-\d{2})/iu', $text, $period)) {
            throw new InvalidArgumentException('Periode laporan Shopee tidak ditemukan.');
        }
        $labels = [
            'product' => 'Harga Produk',
            'refund' => 'Jumlah Pengembalian Dana',
            'subtotal' => 'Subtotal Pesanan',
            'shipping' => 'Subtotal Ongkos Kirim',
            'subsidy' => 'Voucher & Subsidi',
            'platform' => 'Biaya Platform',
            'free_shipping' => 'Biaya Gratis Ongkir XTRA',
            'service' => 'Biaya Layanan',
            'promotion' => 'Biaya Promosi',
            'other' => 'Biaya Lainnya',
            'tax' => 'Pajak',
            'additional' => 'Subtotal Biaya Layanan Tambahan',
            'income' => 'Total Penghasilan',
        ];
        $summary = preg_split('/Rincian Dana Dilepaskan/iu', $text, 2)[0];
        $values = [];
        foreach ($labels as $key => $label) {
            if (!preg_match('/(?:^|\R)\h*'.preg_quote($label, '/').'\h*(?:\R\h*)?(?:Rp\h*)?(-?\d[\d,.]*)\h*(?=\R|$)/imu', $summary, $m)) {
                throw new InvalidArgumentException('Komponen PDF tidak ditemukan: '.$label);
            }
            $values[$key] = (int) str_replace([',', '.'], '', $m[1]);
        }
        $sum = array_sum(array_intersect_key($values, array_flip(['subtotal','shipping','subsidy','platform','free_shipping','service','promotion','other','tax','additional'])));
        if ($values['product'] + $values['refund'] !== $values['subtotal'] || $sum !== $values['income']) {
            throw new InvalidArgumentException('Total PDF tidak konsisten; rekonsiliasi dihentikan.');
        }
        return ['from' => $period[1], 'to' => $period[2], 'values' => $values, 'labels' => $labels];
    }
}

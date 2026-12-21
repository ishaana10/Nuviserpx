<?php

declare(strict_types=1);

namespace App\Support;

/** A payment receipt as a PDF: who paid, how much, how, and which invoice it settled. Built in memory. */
final class ReceiptPdf
{
    private static function money(float $v): string
    {
        return number_format($v, 2);
    }

    public static function filename(string $no): string
    {
        return 'Receipt-' . (preg_replace('/[^A-Za-z0-9._-]+/', '-', $no) ?: 'payment') . '.pdf';
    }

    /**
     * @param array<string,mixed> $payment payment_no, payment_date, method, reference, amount
     * @param array<string,mixed> $invoice invoice_no, total, balance (after this payment), status
     * @param array<string,mixed> $customer name, address, tin
     * @param array<string,mixed> $brand   letterhead fields
     * @param array<string,mixed> $tmpl    company template: label_color, footer_notes
     * @param list<array<string,mixed>> $applied invoices this receipt settled (invoice_no, applied, balance, status); when given, replaces the single-invoice block
     */
    public static function render(array $payment, array $invoice, array $customer, array $brand, string $currency, array $tmpl = [], array $applied = []): string
    {
        $t = [PdfDoc::class, 't'];
        $tp = PdfTemplate::from($tmpl);
        $label = $tp->label;
        $f = $tp->font;
        $tx = $tp->text;
        $pdf = new PdfDoc('P', 'mm', 'A4');
        $pdf->bodyFont = $f;
        $pdf->pageBg = $tp->bg;
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->AliasNbPages('{nb}');
        $pdf->SetTitle($t('Receipt ' . (string)($payment['payment_no'] ?? '')));
        $pdf->footerText = $t((string)($brand['name'] ?? '') . ' - Receipt ' . (string)($payment['payment_no'] ?? ''));
        $pdf->AddPage();
        $pdf->letterhead($brand);

        $pdf->Ln(5);
        $pdf->SetFont($f, 'B', 20);
        if ($tp->layout === 'continental') {
            $pdf->SetFillColor($label[0], $label[1], $label[2]);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->Cell(0, 12, '  RECEIPT', 0, 1, 'L', true);
        } else {
            $pdf->SetTextColor($label[0], $label[1], $label[2]);
            $pdf->Cell(0, 10, 'RECEIPT', 0, 1);
        }
        $pdf->Ln(1);

        $pdf->SetTextColor($tx[0], $tx[1], $tx[2]);
        $meta = [
            ['Receipt no.', '#' . (string)($payment['payment_no'] ?? '')],
            ['Date', date('d M Y', strtotime((string)$payment['payment_date']))],
            ['Method', ucwords((string)($payment['method'] ?? '')) ?: '-'],
            ['Reference', (string)($payment['reference'] ?? '') ?: '-'],
        ];
        $top = $pdf->GetY();
        foreach ($meta as [$k, $v]) {
            $pdf->SetFont($f, 'B', 9.5);
            $pdf->Cell(26, 5.5, $k, 0, 0);
            $pdf->SetFont($f, '', 9.5);
            $pdf->Cell(60, 5.5, $t($v), 0, 1);
        }
        $after = $pdf->GetY();

        $pdf->SetXY(110, $top);
        $pdf->SetFont($f, 'B', 8.5);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 5, 'RECEIVED FROM', 0, 1);
        $pdf->SetX(110);
        $pdf->SetFont($f, 'B', 11);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->MultiCell(85, 5.5, $t((string)$customer['name']));
        $pdf->SetFont($f, '', 9);
        $pdf->SetTextColor(90, 100, 115);
        foreach (array_slice(array_filter(array_map('trim', explode("\n", (string)($customer['address'] ?? '')))), 0, 4) as $line) {
            $pdf->SetX(110);
            $pdf->Cell(85, 4.5, $t($line), 0, 1);
        }
        $pdf->SetY(max($after, $pdf->GetY()) + 8);

        // Amount box
        $pdf->SetFillColor(241, 245, 249);
        $pdf->SetFont($f, '', 10);
        $pdf->SetTextColor(71, 85, 105);
        $pdf->Cell(180, 8, $t('  Amount received'), 0, 1, 'L', true);
        $pdf->SetFont($f, 'B', 22);
        $pdf->SetTextColor($label[0], $label[1], $label[2]);
        $pdf->Cell(180, 14, $t('  ' . trim($currency) . ' ' . self::money((float)$payment['amount'])), 0, 1, 'L', true);
        $pdf->Ln(6);

        $pdf->SetFont($f, 'B', 9);
        $pdf->SetTextColor($tx[0], $tx[1], $tx[2]);
        $pdf->Cell(0, 6, 'Applied to', 0, 1);
        if ($applied) {
            $pdf->SetFont($f, 'B', 8.5);
            $pdf->SetFillColor(241, 245, 249);
            $pdf->Cell(60, 6, 'Invoice', 'B', 0, 'L', true);
            $pdf->Cell(40, 6, 'Applied', 'B', 0, 'R', true);
            $pdf->Cell(40, 6, 'Balance now', 'B', 0, 'R', true);
            $pdf->Cell(40, 6, 'Status', 'B', 1, 'R', true);
            foreach ($applied as $a) {
                $pdf->SetFont($f, '', 9.5);
                $pdf->Cell(60, 6, $t('#' . (string)$a['invoice_no']), 'B', 0);
                $pdf->Cell(40, 6, $t(trim($currency) . ' ' . self::money((float)$a['applied'])), 'B', 0, 'R');
                $pdf->Cell(40, 6, $t(trim($currency) . ' ' . self::money(max(0.0, (float)$a['balance']))), 'B', 0, 'R');
                $pdf->Cell(40, 6, $t(ucwords(str_replace('_', ' ', (string)$a['status']))), 'B', 1, 'R');
            }
        } else {
            $rows = [
                ['Invoice', '#' . (string)$invoice['invoice_no']],
                ['Invoice total', trim($currency) . ' ' . self::money((float)$invoice['total'])],
                ['Balance after this payment', trim($currency) . ' ' . self::money(max(0.0, (float)$invoice['balance']))],
                ['Status', ucwords(str_replace('_', ' ', (string)$invoice['status']))],
            ];
            foreach ($rows as [$k, $v]) {
                $pdf->SetFont($f, '', 9.5);
                $pdf->Cell(60, 6, $t($k), 'B', 0);
                $pdf->SetFont($f, 'B', 9.5);
                $pdf->Cell(120, 6, $t($v), 'B', 1, 'R');
            }
        }
        $notes = trim((string)($tmpl['footer_notes'] ?? ''));
        if ($notes !== '') {
            $pdf->Ln(6);
            $pdf->SetFont($f, '', 9);
            $pdf->SetTextColor(90, 100, 115);
            $pdf->MultiCell(180, 4.8, $t($notes));
        }
        $pdf->Ln(8);
        $pdf->SetFont($f, 'I', 9);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 5, 'Thank you for your payment.', 0, 1);

        return $pdf->Output('S');
    }
}

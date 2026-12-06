<?php

namespace App\Services;

use App\Models\Pedido;

/**
 * Genera un PDF de texto (sin dependencias) con el detalle de un pedido, para
 * adjuntarlo a la solicitud de factura.
 */
class ReciboPedidoPdf
{
    private const WIDTH = 72;

    private const LINES_PER_PAGE = 58;

    public function render(Pedido $pedido): string
    {
        return $this->document(array_chunk($this->lines($pedido), self::LINES_PER_PAGE));
    }

    private function lines(Pedido $pedido): array
    {
        $fecha = $pedido->created_at?->copy()->timezone('America/Mexico_City')->format('d/m/Y H:i');

        $lines = [
            'POP PEROTE',
            'Justo Sierra No. 11, Col. Amado Nervo, Perote, Veracruz',
            'Tel. 282-825-32-43',
            str_repeat('-', self::WIDTH),
            'COMPROBANTE DE PEDIDO (no es un comprobante fiscal)',
            "Folio: {$pedido->folio}",
            "Fecha: {$fecha}",
            "Cliente: {$pedido->cliente_nombre}",
            'Entrega: ' . match ($pedido->tipo_entrega) {
                'domicilio' => 'A domicilio',
                'mesa' => 'En mesa',
                default => 'Para recoger',
            },
            "Método de pago: {$pedido->metodo_pago}",
            str_repeat('-', self::WIDTH),
        ];

        foreach ($pedido->itemsRelation as $item) {
            $lines[] = $this->row("{$item->cantidad} x {$item->nombre_snapshot}", (float) $item->subtotal);

            foreach ((array) $item->opciones_seleccionadas as $option) {
                $name = $option['nombre_opcion'] ?? $option['name'] ?? null;
                if ($name) {
                    $lines[] = '    ' . $name;
                }
            }
        }

        $lines[] = str_repeat('-', self::WIDTH);
        $lines[] = $this->row('Subtotal', (float) $pedido->subtotal);
        $lines[] = $this->row('Envío', (float) $pedido->costo_envio);
        if ((float) $pedido->descuento > 0) {
            $lines[] = $this->row('Descuento', -(float) $pedido->descuento);
        }
        $lines[] = $this->row('TOTAL (MXN)', (float) $pedido->total);

        return $lines;
    }

    private function row(string $label, float $amount): string
    {
        $value = number_format($amount, 2);
        $labelWidth = self::WIDTH - 14;

        return mb_str_pad(mb_substr($label, 0, $labelWidth), $labelWidth) . str_pad('$' . $value, 14, ' ', STR_PAD_LEFT);
    }

    private function document(array $pages): string
    {
        // Objetos: 1 catálogo, 2 páginas, 3 fuente y luego (página, contenido) por hoja.
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>',
        ];
        $kids = [];

        foreach ($pages as $index => $lines) {
            $page = 4 + $index * 2;
            $content = $page + 1;
            $kids[] = "{$page} 0 R";

            $stream = "BT /F1 10 Tf 13 TL 50 790 Td\n";
            foreach ($lines as $line) {
                $stream .= '(' . $this->escape($line) . ") Tj T*\n";
            }
            $stream .= 'ET';

            $objects[$page] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents {$content} 0 R >>";
            $objects[$content] = '<< /Length ' . strlen($stream) . " >>\nstream\n{$stream}\nendstream";
        }

        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xref = strlen($pdf);
        $size = count($objects) + 1;
        $pdf .= "xref\n0 {$size}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf . "trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    private function escape(string $text): string
    {
        $text = preg_replace('/[\r\n\t]+/', ' ', $text);
        $text = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}

<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Http;

/** Componente PdfHelper del módulo Helpers: encapsula su responsabilidad dentro de la aplicación. */
class PdfHelper
{
    /**
     * Convierte un documento PDF a imágenes para los consumidores que necesitan una representación gráfica.
     */
    public static function pdfToPng(string $pdfPath, string $pngPath): bool
    {
        if (!file_exists($pdfPath)) {
            return false;
        }

        if (file_exists($pngPath)) {
            return true;
        }

        // Llamada a la API externa
        $response = Http::attach(
            'file', file_get_contents($pdfPath), basename($pdfPath)
        )->post('https://api.pdf2png.com/v1/convert', [
            'output' => 'png',
        ]);

        // Convertimos la respuesta a string (binario)
        $binary = (string) $response;

        // Si está vacío, falló
        if (empty($binary)) {
            return false;
        }

        // Guardamos el PNG
        file_put_contents($pngPath, $binary);

        return true;
    }
}
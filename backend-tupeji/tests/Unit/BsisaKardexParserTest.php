<?php

namespace Tests\Unit;

use App\BsisaClient;
use PHPUnit\Framework\TestCase;

class BsisaKardexParserTest extends TestCase
{
    public function test_extrae_la_marca_del_kardex_comprimido(): void
    {
        $pdf = $this->pdfConTexto("BT\n(Marca: )Tj\n(VOLVO)Tj\nET");

        $this->assertSame('VOLVO', (new BsisaClient)->parseKardexMarca($pdf));
    }

    public function test_extrae_la_marca_cuando_esta_en_el_mismo_token(): void
    {
        $pdf = $this->pdfConTexto('BT (Marca: TOYOTA)Tj ET');

        $this->assertSame('TOYOTA', (new BsisaClient)->parseKardexMarca($pdf));
    }

    public function test_devuelve_null_si_el_kardex_no_tiene_marca(): void
    {
        $pdf = $this->pdfConTexto('BT (Placa: 1443IZC)Tj ET');

        $this->assertNull((new BsisaClient)->parseKardexMarca($pdf));
    }

    private function pdfConTexto(string $text): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Length 4 >>\nstream\n".gzcompress($text)."\nendstream\nendobj\n";
    }
}

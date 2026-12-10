<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Planilha .xlsx simples (Office Open XML) gerada com o ZipArchive do PHP — sem biblioteca nova no composer (o
 * composer.lock é gerado no servidor). Várias abas; célula = texto, número ou ['valor' => …, 'estilo' => …].
 * Estilos: cabecalho (negrito com fundo), titulo (negrito maior), total (negrito), horas ([h]:mm — valor em MINUTOS),
 * horas_total, pct (0,0% — valor em fração), pct_total, quebra (texto que quebra linha). Texto vai sempre como texto
 * (inlineStr): "=…" nunca vira fórmula.
 */
final class PlanilhaXlsx
{
    private const ESTILOS = ['padrao' => 0, 'cabecalho' => 1, 'horas' => 2, 'pct' => 3, 'titulo' => 4, 'horas_total' => 5,
        'pct_total' => 6, 'total' => 7, 'quebra' => 8];

    /** @var list<array{nome: string, linhas: list<list<mixed>>, larguras: list<float>}> */
    private array $abas = [];

    /**
     * @param  list<list<mixed>>  $linhas
     * @param  list<float>  $larguras  largura de cada coluna (em caracteres)
     */
    public function aba(string $nome, array $linhas, array $larguras = []): self
    {
        $nome = mb_substr(trim(preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', $nome)) ?: 'Planilha', 0, 31);
        $usados = array_column($this->abas, 'nome');
        for ($base = $nome, $n = 2; in_array($nome, $usados, true); $n++) {
            $nome = mb_substr($base, 0, 28).' '.$n;
        }
        $this->abas[] = ['nome' => $nome, 'linhas' => $linhas, 'larguras' => $larguras];

        return $this;
    }

    public function salvar(string $caminho): void
    {
        if ($this->abas === []) {
            $this->aba('Planilha', []);
        }
        $zip = new ZipArchive;
        if ($zip->open($caminho, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível criar a planilha.');
        }
        $zip->addFromString('[Content_Types].xml', $this->tipos());
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->livro());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->relacoesLivro());
        $zip->addFromString('xl/styles.xml', $this->estilos());
        foreach ($this->abas as $i => $aba) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $this->folha($aba));
        }
        $zip->close();
    }

    /** Resposta de download (arquivo temporário apagado depois de enviado). */
    public function download(string $arquivo): BinaryFileResponse
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->salvar($tmp);

        return response()->download($tmp, $arquivo, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function tipos(): string
    {
        $folhas = '';
        foreach ($this->abas as $i => $_) {
            $folhas .= '<Override PartName="/xl/worksheets/sheet'.($i + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$folhas.'</Types>';
    }

    private function livro(): string
    {
        $folhas = '';
        foreach ($this->abas as $i => $aba) {
            $folhas .= '<sheet name="'.$this->xml($aba['nome']).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$folhas.'</sheets></workbook>';
    }

    private function relacoesLivro(): string
    {
        $rel = '';
        foreach ($this->abas as $i => $_) {
            $rel .= '<Relationship Id="rId'.($i + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.($i + 1).'.xml"/>';
        }
        $rel .= '<Relationship Id="rId'.(count($this->abas) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rel.'</Relationships>';
    }

    private function estilos(): string
    {
        // numFmt 164 = horas acumuladas; 165 = porcentagem com 1 casa.
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="2"><numFmt numFmtId="164" formatCode="[h]:mm"/><numFmt numFmtId="165" formatCode="0.0%"/></numFmts>'
            .'<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="14"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE4F3EB"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color rgb="FF7D9183"/></bottom><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="9">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'                                                      // padrao
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment wrapText="1" vertical="center"/></xf>' // cabecalho
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'                              // horas
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'                              // pct
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                        // titulo
            .'<xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'                // horas_total
            .'<xf numFmtId="165" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'                // pct_total
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                        // total
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf>' // quebra
            .'</cellXfs></styleSheet>';
    }

    /** @param array{nome: string, linhas: list<list<mixed>>, larguras: list<float>} $aba */
    private function folha(array $aba): string
    {
        $colunas = '';
        foreach ($aba['larguras'] as $i => $largura) {
            $colunas .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.(float) $largura.'" customWidth="1"/>';
        }
        $linhas = '';
        foreach ($aba['linhas'] as $l => $linha) {
            $celulas = '';
            foreach (array_values($linha) as $c => $celula) {
                $celulas .= $this->celula(self::coluna($c).($l + 1), $celula);
            }
            $linhas .= '<row r="'.($l + 1).'">'.$celulas.'</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .($colunas !== '' ? '<cols>'.$colunas.'</cols>' : '')
            .'<sheetData>'.$linhas.'</sheetData></worksheet>';
    }

    private function celula(string $ref, mixed $celula): string
    {
        $estilo = 'padrao';
        if (is_array($celula)) {
            $estilo = $celula['estilo'] ?? 'padrao';
            $celula = $celula['valor'] ?? null;
        }
        $s = self::ESTILOS[$estilo] ?? 0;
        if ($celula === null || $celula === '') {
            return $s ? '<c r="'.$ref.'" s="'.$s.'"/>' : '';
        }
        if (is_int($celula) || is_float($celula)) {
            // Horas: o valor vem em minutos e o Excel guarda dias.
            $numero = in_array($estilo, ['horas', 'horas_total'], true) ? $celula / 1440 : $celula;

            return '<c r="'.$ref.'" s="'.$s.'"><v>'.rtrim(rtrim(sprintf('%.10F', $numero), '0'), '.').'</v></c>';
        }

        return '<c r="'.$ref.'" s="'.$s.'" t="inlineStr"><is><t xml:space="preserve">'.$this->xml((string) $celula).'</t></is></c>';
    }

    /** 0 → A, 25 → Z, 26 → AA. */
    public static function coluna(int $indice): string
    {
        $nome = '';
        for ($n = $indice + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $nome = chr(65 + ($n - 1) % 26).$nome;
        }

        return $nome;
    }

    private function xml(string $texto): string
    {
        // Tira caracteres de controle que o XML não aceita.
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $texto), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

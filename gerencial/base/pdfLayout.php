<?php
/**
 * pdfLayout.php — Layout padrão dos PDFs do AutoDoc Gerencial (FPDF)
 *
 * Mesma identidade visual das telas (design-system.css): laranja, cinzas
 * neutros, cartões com cabeçalho tingido, KPIs e tabelas zebradas.
 *
 * Uso:
 *   require_once __DIR__ . '/../base/pdfLayout.php';
 *   $pdf = new AdPDF('P');                       // ou 'L' (paisagem)
 *   $pdf->titulo    = 'Relatório de Caixa';
 *   $pdf->subtitulo = 'Período: 01/12/2026 a 06/12/2026';
 *   $pdf->carregaEmpresa($_SESSION['idEmpresa']);
 *   $pdf->AddPage();
 *   $pdf->kpis([['Entradas', 'R$ 10,00', 'success'], ...]);
 *   $pdf->secao('Movimentos');
 *   $pdf->tabela([['Data',30,'C'], ['Descrição',0,'L'], ['Valor',30,'R']], $linhas);
 *   $pdf->Output('I', 'arquivo.pdf');
 *
 * Todos os textos podem ser passados em UTF-8; a conversão para o
 * ISO-8859-1 do FPDF é feita aqui (função adPdfTxt()).
 */
require_once __DIR__ . '/fpdf/fpdf.php';

if (!function_exists('adPdfTxt')) {
    /** UTF-8 → ISO-8859-1 (FPDF não aceita UTF-8). Evita converter duas vezes. */
    function adPdfTxt($txt)
    {
        $txt = (string)($txt ?? '');
        if ($txt === '' || !mb_check_encoding($txt, 'UTF-8')) return $txt;
        $txt = str_replace(['–', '—', '“', '”', '‘', '’', '•', '…'], ['-', '-', '"', '"', "'", "'", '-', '...'], $txt);
        return mb_convert_encoding($txt, 'ISO-8859-1', 'UTF-8');
    }
}

if (!function_exists('adPdfMoeda')) {
    function adPdfMoeda($v, $prefixo = 'R$ ')
    {
        return $prefixo . number_format((float)$v, 2, ',', '.');
    }
}

class AdPDF extends FPDF
{
    /* Paleta (mesmas cores do design-system.css) */
    const COR = [
        'primary'      => [234, 88, 12],    // --primary
        'accent'       => [249, 115, 22],   // --accent
        'primary-soft' => [255, 247, 237],  // --primary-soft
        'primary-bd'   => [254, 215, 170],  // --primary-border
        'text'         => [15, 23, 42],     // --text
        'muted'        => [100, 116, 139],  // --text-muted
        'subtle'       => [148, 163, 184],  // --text-subtle
        'border'       => [223, 228, 236],  // --border
        'bg'           => [246, 247, 250],  // zebra/fundos
        'header'       => [241, 245, 249],  // cabeçalho de tabela
        'success'      => [22, 163, 74],
        'success-soft' => [240, 253, 244],
        'danger'       => [220, 38, 38],
        'danger-soft'  => [254, 242, 242],
        'warning'      => [217, 119, 6],
        'warning-soft' => [255, 251, 235],
        'info'         => [8, 145, 178],
        'info-soft'    => [236, 254, 255],
        'white'        => [255, 255, 255],
    ];

    public $titulo     = '';
    public $subtitulo  = '';
    public $empresa    = [];      // ['Nome','Documento','Email','Telefone']
    public $logoArq    = '';      // caminho de imagem (opcional)
    public $rodapeInfo = 'AutoDoc Gerencial';
    protected $_tmp    = [];
    protected $_zebra  = false;
    protected $_colsTabela = null;

    public function __construct($orientacao = 'P', $unidade = 'mm', $tamanho = 'A4')
    {
        parent::__construct($orientacao, $unidade, $tamanho);
        $this->SetMargins(12, 12, 12);
        $this->SetAutoPageBreak(true, 18);
        $this->AliasNbPages();
        $this->SetTitle(adPdfTxt('AutoDoc Gerencial'));
        $this->SetCreator('AutoDoc Gerencial');
    }

    /* ---------------- dados da empresa ---------------- */
    public function carregaEmpresa($idEmpresa)
    {
        if (!function_exists('ExSqlNET')) return $this;
        try {
            $e = ExSqlNET("SELECT * FROM empresa WHERE id = ?", null, [(int)$idEmpresa])[0] ?? [];
        } catch (\Throwable $ex) { $e = []; }
        $this->empresa = [
            'Nome'      => $e['Nome'] ?? $e['nome'] ?? '',
            'Documento' => $e['Documento'] ?? $e['documento'] ?? '',
            'Email'     => $e['Email'] ?? $e['email'] ?? '',
            'Telefone'  => $e['Telefone'] ?? $e['telefone'] ?? '',
            'Cidade'    => trim(($e['Cidade'] ?? '') . (!empty($e['UF']) ? '/' . $e['UF'] : '')),
        ];
        // logo do usuário logado (mesma usada na procuração), se houver
        try {
            if (!empty($_SESSION['usuario_id'])) {
                $u = ExSqlNET("SELECT LogoBase64 FROM user WHERE id = ?", null, [(int)$_SESSION['usuario_id']])[0] ?? [];
                $this->defineLogoBase64($u['LogoBase64'] ?? '');
            }
        } catch (\Throwable $ex) { /* sem logo */ }
        return $this;
    }

    public function defineLogoBase64($b64)
    {
        if (!$b64 || !preg_match('/^data:image\/(png|jpe?g);base64,/i', $b64, $t)) return;
        $bin = base64_decode(substr($b64, strpos($b64, ',') + 1));
        if ($bin === false) return;
        $ext = strtolower($t[1]) === 'png' ? 'png' : 'jpg';
        $arq = tempnam(sys_get_temp_dir(), 'adlogo_') . '.' . $ext;
        if (@file_put_contents($arq, $bin) && @getimagesize($arq)) {
            $this->logoArq = $arq;
            $this->_tmp[] = $arq;
        }
    }

    public function __destruct()
    {
        foreach ($this->_tmp as $f) @unlink($f);
    }

    /* ---------------- helpers de cor ---------------- */
    public function cor($nome, $tipo = 'text')
    {
        $c = self::COR[$nome] ?? self::COR['text'];
        if ($tipo === 'fill') $this->SetFillColor($c[0], $c[1], $c[2]);
        elseif ($tipo === 'draw') $this->SetDrawColor($c[0], $c[1], $c[2]);
        else $this->SetTextColor($c[0], $c[1], $c[2]);
        return $this;
    }

    public function larguraUtil()
    {
        return $this->GetPageWidth() - $this->lMargin - $this->rMargin;
    }

    /* ---------------- cabeçalho / rodapé ---------------- */
    function Header()
    {
        $w = $this->GetPageWidth();
        // faixa laranja superior
        $this->cor('primary', 'fill');
        $this->Rect(0, 0, $w, 3, 'F');

        $x = $this->lMargin;
        $y = 9;
        $temLogo = $this->logoArq && file_exists($this->logoArq);
        if ($temLogo) {
            try {
                [$iw, $ih] = @getimagesize($this->logoArq) ?: [1, 1];
                $lw = 26; $lh = 14;                       // caixa máxima do logo (mm)
                if ($iw / max(1, $ih) > $lw / $lh) $lh = $lw * $ih / max(1, $iw); else $lw = $lh * $iw / max(1, $ih);
                $this->Image($this->logoArq, $x, $y - 1 + (14 - $lh) / 2, $lw, $lh);
                $x += $lw + 4;
            } catch (\Throwable $e) { $temLogo = false; }
        }

        // empresa (esquerda)
        $this->SetXY($x, $y);
        $this->SetFont('Arial', 'B', 12);
        $this->cor('text');
        $nome = $this->empresa['Nome'] ?? '';
        // nome da empresa nunca invade a metade direita (área do título)
        $nomeTxt = adPdfTxt($nome !== '' ? $nome : 'AutoDoc Gerencial');
        $larguraNome = $w / 2 - $x - 4;
        while ($this->GetStringWidth($nomeTxt) > $larguraNome && strlen($nomeTxt) > 4) $nomeTxt = rtrim(substr($nomeTxt, 0, -4)) . '...';
        $this->Cell($larguraNome, 6, $nomeTxt, 0, 2, 'L');
        $this->SetFont('Arial', '', 8);
        $this->cor('muted');
        $linha = array_filter([
            !empty($this->empresa['Documento']) ? 'CNPJ/CPF: ' . $this->empresa['Documento'] : '',
            $this->empresa['Telefone'] ?? '',
        ]);
        if ($linha) $this->Cell($w / 2, 4, adPdfTxt(implode('  |  ', $linha)), 0, 2, 'L');
        $linha2 = array_filter([$this->empresa['Email'] ?? '', $this->empresa['Cidade'] ?? '']);
        if ($linha2) $this->Cell($w / 2, 4, adPdfTxt(implode('  |  ', $linha2)), 0, 2, 'L');

        // título (direita)
        // título (direita): diminui a fonte até caber; se ainda não couber, quebra em 2 linhas
        $larguraTit = $w / 2 - $this->rMargin;
        $tit = adPdfTxt(mb_strtoupper($this->titulo, 'UTF-8'));
        $fs = 14;
        $this->SetFont('Arial', 'B', $fs);
        while ($fs > 10 && $this->GetStringWidth($tit) > $larguraTit) { $fs -= 0.5; $this->SetFont('Arial', 'B', $fs); }
        $this->cor('primary');
        $this->SetXY($w / 2, $y);
        if ($this->GetStringWidth($tit) > $larguraTit) {
            $this->MultiCell($larguraTit, 5, $tit, 0, 'R');
            $this->SetX($w / 2);
        } else {
            $this->Cell($larguraTit, 7, $tit, 0, 2, 'R');
        }
        if ($this->subtitulo !== '') {
            $this->SetFont('Arial', '', 8.5);
            $this->cor('muted');
            $this->Cell($w / 2 - $this->rMargin, 5, adPdfTxt($this->subtitulo), 0, 2, 'R');
        }

        // linha separadora
        $yl = 29;
        $this->cor('border', 'draw');
        $this->SetLineWidth(0.3);
        $this->Line($this->lMargin, $yl, $w - $this->rMargin, $yl);
        $this->cor('accent', 'draw');
        $this->SetLineWidth(0.8);
        $this->Line($this->lMargin, $yl, $this->lMargin + 30, $yl);
        $this->SetLineWidth(0.2);

        $this->SetY($yl + 5);
        $this->cor('text');

        // repete o cabeçalho da tabela que estava aberta na página anterior
        if ($this->_colsTabela && $this->PageNo() > 1) {
            $this->cabecalhoTabela($this->_colsTabela);
        }
    }

    function Footer()
    {
        $this->SetY(-12);
        $w = $this->GetPageWidth();
        $this->cor('border', 'draw');
        $this->SetLineWidth(0.2);
        $this->Line($this->lMargin, $this->GetY() - 1, $w - $this->rMargin, $this->GetY() - 1);
        $this->SetFont('Arial', '', 7.5);
        $this->cor('subtle');
        $this->Cell(0, 6, adPdfTxt('Gerado em ' . date('d/m/Y H:i') . '  •  ' . $this->rodapeInfo), 0, 0, 'L');
        $this->SetX($this->lMargin);
        $this->Cell(0, 6, adPdfTxt('Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
    }

    /* ---------------- blocos ---------------- */

    /** Título de seção com barrinha laranja */
    public function secao($titulo, $direita = '')
    {
        $this->garanteEspaco(16);
        $this->Ln(2);
        $y = $this->GetY();
        $this->cor('accent', 'fill');
        $this->Rect($this->lMargin, $y + 1, 1.2, 5, 'F');
        $this->SetX($this->lMargin + 3);
        $this->SetFont('Arial', 'B', 10.5);
        $this->cor('text');
        $this->Cell($this->larguraUtil() - 3, 7, adPdfTxt($titulo), 0, 0, 'L');
        if ($direita !== '') {
            $this->SetX($this->lMargin);
            $this->SetFont('Arial', '', 8.5);
            $this->cor('muted');
            $this->Cell($this->larguraUtil(), 7, adPdfTxt($direita), 0, 0, 'R');
        }
        $this->Ln(9);
        $this->cor('text');
    }

    /**
     * Cartões de KPI lado a lado.
     * $itens = [[rotulo, valor, cor('success'|'danger'|'info'|'primary'|'warning'|'text')], ...]
     */
    public function kpis(array $itens, $altura = 18)
    {
        if (!$itens) return;
        $this->garanteEspaco($altura + 4);
        $gap = 4;
        $n = count($itens);
        $wc = ($this->larguraUtil() - $gap * ($n - 1)) / $n;
        $y = $this->GetY();
        foreach ($itens as $i => $it) {
            [$rot, $val] = $it;
            $c = $it[2] ?? 'primary';
            $x = $this->lMargin + $i * ($wc + $gap);
            $soft = isset(self::COR[$c . '-soft']) ? $c . '-soft' : 'primary-soft';
            $this->cor($soft, 'fill');
            $this->cor('border', 'draw');
            $this->Rect($x, $y, $wc, $altura, 'DF');
            $this->cor($c, 'fill');
            $this->Rect($x, $y, 1.4, $altura, 'F');
            $this->SetXY($x + 4, $y + 2.5);
            $this->SetFont('Arial', '', 7.5);
            $this->cor('muted');
            $this->Cell($wc - 6, 4, adPdfTxt(mb_strtoupper($rot, 'UTF-8')), 0, 2, 'L');
            $this->SetFont('Arial', 'B', 13);
            $this->cor($c === 'text' ? 'text' : $c);
            $this->Cell($wc - 6, 8, adPdfTxt($val), 0, 0, 'L');
        }
        $this->SetY($y + $altura + 4);
        $this->cor('text');
    }

    /** Selo/etiqueta colorido (ex.: status) na linha atual */
    public function selo($texto, $c = 'primary', $alinhar = 'L')
    {
        $this->SetFont('Arial', 'B', 8.5);
        $t = adPdfTxt(mb_strtoupper($texto, 'UTF-8'));
        $w = $this->GetStringWidth($t) + 8;
        $x = $alinhar === 'R' ? $this->GetPageWidth() - $this->rMargin - $w
           : ($alinhar === 'C' ? ($this->GetPageWidth() - $w) / 2 : $this->GetX());
        $soft = isset(self::COR[$c . '-soft']) ? $c . '-soft' : 'primary-soft';
        $this->cor($soft, 'fill');
        $this->cor($c, 'draw');
        $this->SetX($x);
        $this->cor($c);
        $this->Cell($w, 6.5, $t, 1, 1, 'C', true);
        $this->cor('text');
        $this->cor('border', 'draw');
    }

    /**
     * Grade de campos rótulo/valor em N colunas, dentro de um cartão.
     * $campos = [['Rótulo', 'valor'], ...]  (valor vazio vira "—")
     */
    public function campos(array $campos, $colunas = 2)
    {
        $campos = array_values(array_filter($campos, fn($c) => $c !== null));
        if (!$campos) return;
        $wu = $this->larguraUtil();
        $wc = $wu / $colunas;
        $lh = 11;
        $linhas = (int)ceil(count($campos) / $colunas);
        $this->garanteEspaco(min($linhas, 3) * $lh + 4);
        $y0 = $this->GetY();
        $yIni = $y0;
        // fundo do cartão (desenhado por linha para suportar quebra de página)
        for ($l = 0; $l < $linhas; $l++) {
            if ($this->GetY() + $lh > $this->PageBreakTrigger) {
                $this->AddPage();
                $yIni = $this->GetY();
            }
            $y = $this->GetY();
            $this->cor('white', 'fill');
            $this->cor('border', 'draw');
            $this->Rect($this->lMargin, $y, $wu, $lh, 'DF');
            for ($c = 0; $c < $colunas; $c++) {
                $idx = $l * $colunas + $c;
                if (!isset($campos[$idx])) continue;
                [$rot, $val] = $campos[$idx];
                $x = $this->lMargin + $c * $wc;
                if ($c > 0) { $this->cor('border', 'draw'); $this->Line($x, $y, $x, $y + $lh); }
                $this->SetXY($x + 3, $y + 1.3);
                $this->SetFont('Arial', '', 7);
                $this->cor('muted');
                $this->Cell($wc - 6, 3.6, adPdfTxt(mb_strtoupper($rot, 'UTF-8')), 0, 2, 'L');
                $this->SetFont('Arial', 'B', 9.5);
                $this->cor('text');
                $v = trim((string)$val) === '' ? '—' : (string)$val;
                $this->Cell($wc - 6, 5.2, $this->cortaTexto(adPdfTxt($v), $wc - 6), 0, 0, 'L');
            }
            $this->SetY($y + $lh);
        }
        $this->Ln(3);
    }

    /** Bloco de texto livre (observações) em cartão */
    public function textoLivre($texto)
    {
        $texto = trim((string)$texto);
        if ($texto === '') return;
        $this->SetFont('Arial', '', 9);
        $this->cor('text');
        $this->cor('bg', 'fill');
        $this->cor('border', 'draw');
        $this->MultiCell(0, 5, adPdfTxt($texto), 1, 'L', true);
        $this->Ln(3);
    }

    /* ---------------- tabela ---------------- */

    /**
     * Calcula larguras: 0 = ocupa o restante (divide entre as colunas 0).
     * $cols = [[titulo, largura, alinhamento], ...]
     */
    protected function resolveColunas(array $cols)
    {
        $wu = $this->larguraUtil();
        $fixo = 0; $flex = 0;
        foreach ($cols as $c) { if (($c[1] ?? 0) > 0) $fixo += $c[1]; else $flex++; }
        $resto = $flex ? max(10, ($wu - $fixo) / $flex) : 0;
        foreach ($cols as &$c) {
            $c[1] = ($c[1] ?? 0) > 0 ? $c[1] : $resto;
            $c[2] = $c[2] ?? 'L';
        }
        return $cols;
    }

    public function cabecalhoTabela(array $cols)
    {
        $this->SetFont('Arial', 'B', 8);
        $this->cor('primary-soft', 'fill');
        $this->cor('primary-bd', 'draw');
        $this->cor('primary');
        foreach ($cols as $c) {
            $this->Cell($c[1], 7.5, adPdfTxt(mb_strtoupper($c[0], 'UTF-8')), 'TB', 0, $c[2], true);
        }
        $this->Ln();
        $this->_zebra = false;
        $this->cor('text');
    }

    /** Abre uma tabela (desenha o cabeçalho e repete em nova página) */
    public function iniciaTabela(array $cols)
    {
        $cols = $this->resolveColunas($cols);
        $this->garanteEspaco(16);
        $this->cabecalhoTabela($cols);
        $this->_colsTabela = $cols;
        return $cols;
    }

    public function fechaTabela()
    {
        $this->_colsTabela = null;
        $this->Ln(2);
    }

    /**
     * Uma linha da tabela.
     * $valores = ['texto', ...] ou ['texto', ['texto', 'success'|'danger'|..., 'B'?]]
     */
    public function linhaTabela(array $valores, $altura = 6.5, $negrito = false)
    {
        $cols = $this->_colsTabela;
        if (!$cols) return;
        if ($this->GetY() + $altura > $this->PageBreakTrigger) $this->AddPage();
        $this->cor($this->_zebra ? 'bg' : 'white', 'fill');
        $this->cor('border', 'draw');
        foreach ($cols as $i => $c) {
            $v = $valores[$i] ?? '';
            $cor = 'text'; $estilo = $negrito ? 'B' : '';
            if (is_array($v)) { $cor = $v[1] ?? 'text'; $estilo = $v[2] ?? $estilo; $v = $v[0]; }
            $this->SetFont('Arial', $estilo, 8.5);
            $this->cor($cor);
            $this->Cell($c[1], $altura, $this->cortaTexto(adPdfTxt($v), $c[1] - 2), 'B', 0, $c[2], true);
        }
        $this->Ln();
        $this->_zebra = !$this->_zebra;
        $this->cor('text');
    }

    /** Linha de total destacada (fundo laranja claro) */
    public function totalTabela(array $valores, $altura = 7.5)
    {
        $cols = $this->_colsTabela;
        if (!$cols) return;
        if ($this->GetY() + $altura > $this->PageBreakTrigger) $this->AddPage();
        $this->cor('primary-soft', 'fill');
        $this->cor('primary-bd', 'draw');
        foreach ($cols as $i => $c) {
            $v = $valores[$i] ?? '';
            $cor = 'text';
            if (is_array($v)) { $cor = $v[1] ?? 'text'; $v = $v[0]; }
            $this->SetFont('Arial', 'B', 9);
            $this->cor($cor);
            $this->Cell($c[1], $altura, adPdfTxt($v), 'TB', 0, $c[2], true);
        }
        $this->Ln();
        $this->cor('text');
    }

    /** Atalho: tabela completa */
    public function tabela(array $cols, array $linhas, $total = null)
    {
        $this->iniciaTabela($cols);
        if (!$linhas) {
            $this->SetFont('Arial', 'I', 9);
            $this->cor('muted');
            $this->Cell(0, 10, adPdfTxt('Nenhum registro encontrado.'), 'B', 1, 'C');
            $this->cor('text');
        }
        foreach ($linhas as $l) $this->linhaTabela($l);
        if ($total) $this->totalTabela($total);
        $this->fechaTabela();
    }

    /** Linha de resumo alinhada à direita: "Rótulo  R$ 0,00" */
    public function resumoDireita($rotulo, $valor, $c = 'primary')
    {
        $this->garanteEspaco(12);
        $w = 80;
        $x = $this->GetPageWidth() - $this->rMargin - $w;
        $this->SetX($x);
        $this->cor('primary-soft', 'fill');
        $this->cor('primary-bd', 'draw');
        $this->SetFont('Arial', '', 9);
        $this->cor('muted');
        $this->Cell($w * 0.5, 9, adPdfTxt($rotulo), 'LTB', 0, 'L', true);
        $this->SetFont('Arial', 'B', 12);
        $this->cor($c);
        $this->Cell($w * 0.5, 9, adPdfTxt($valor), 'RTB', 1, 'R', true);
        $this->cor('text');
    }

    /** Área de assinatura */
    public function assinatura($nome, $legenda = '')
    {
        $this->garanteEspaco(28);
        $this->Ln(14);
        $w = 90;
        $x = ($this->GetPageWidth() - $w) / 2;
        $this->cor('text', 'draw');
        $this->Line($x, $this->GetY(), $x + $w, $this->GetY());
        $this->Ln(1.5);
        $this->SetFont('Arial', 'B', 9);
        $this->cor('text');
        $this->Cell(0, 5, adPdfTxt($nome), 0, 1, 'C');
        if ($legenda !== '') {
            $this->SetFont('Arial', '', 8);
            $this->cor('muted');
            $this->Cell(0, 4, adPdfTxt($legenda), 0, 1, 'C');
        }
        $this->cor('text');
    }

    /* ---------------- utilitários ---------------- */
    public function garanteEspaco($mm)
    {
        if ($this->GetY() + $mm > $this->PageBreakTrigger) {
            $cols = $this->_colsTabela; $this->_colsTabela = null;
            $this->AddPage();
            $this->_colsTabela = $cols;
        }
    }

    /** Corta o texto (já em ISO-8859-1) para caber na largura, com reticências */
    public function cortaTexto($txt, $largura)
    {
        if ($this->GetStringWidth($txt) <= $largura) return $txt;
        while ($txt !== '' && $this->GetStringWidth($txt . '...') > $largura) {
            $txt = substr($txt, 0, -1);
        }
        return rtrim($txt) . '...';
    }
}

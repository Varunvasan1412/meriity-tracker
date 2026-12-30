<?php

namespace App\Support;

/**
 * Writes an Excel workbook: styled cells, tables with filters, column charts and print settings. Self-contained, because
 * PHP's zip extension isn't on every machine this runs on. A cell is null, a value, or [value, style]. A value is text,
 * a number, or ['f' => formula, 'v' => its result]. Text is always stored as text, so a task called "=1+1" can't run.
 */
class Xlsx
{
    private array $sheets = [];

    private array $styles = ['' => 0];

    private array $xfs = ['<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'];

    private array $fonts = ['<font><sz val="11"/><color rgb="FF101010"/><name val="Calibri"/><family val="2"/></font>'];

    private array $fills = ['<fill><patternFill patternType="none"/></fill>', '<fill><patternFill patternType="gray125"/></fill>'];

    private array $borders = ['<border><left/><right/><top/><bottom/><diagonal/></border>'];

    private array $formats = [];

    /** @param array<string, array> $looks style name => size, bold, link, color, fill, top, bottom, format, align, valign, indent, wrap */
    public function __construct(private string $title, private string $author, private array $looks) {}

    /**
     * $o: widths (per column), freeze (rows that stay on top), table [first row, columns] (a filterable table down to the
     * last row), chart [title, first row, last row, label column, value column, sheet, at [col, row, col, row]],
     * merge (ranges), heights [row => points], links [cell => address], wide (landscape).
     */
    public function sheet(string $name, array $rows, array $o = []): void
    {
        $this->sheets[] = [$name, $rows, $o];
    }

    /** Days since 1900 as Excel counts them, for a cell with a date format. */
    public static function date(?string $day): ?int
    {
        return $day ? intdiv((int) strtotime("$day UTC"), 86400) + 25569 : null;
    }

    public function output(): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pack = 'http://schemas.openxmlformats.org/package/2006';
        $files = [];
        $types = $list = $rels = $names = '';
        $tables = $charts = 0;
        foreach ($this->sheets as $i => [$name, $rows, $o]) {
            $n = $i + 1;
            $own = $parts = '';
            $links = '';
            foreach (array_keys($o['links'] ?? []) as $k => $cell) {
                $own .= '<Relationship Id="link'.$k.'" Type="'.$rel.'/hyperlink" Target="'.$this->esc($o['links'][$cell]).'" TargetMode="External"/>';
                $links .= '<hyperlink ref="'.$cell.'" r:id="link'.$k.'"/>';
            }
            if (isset($o['chart'])) {
                $charts++;
                $own .= '<Relationship Id="draw" Type="'.$rel.'/drawing" Target="../drawings/drawing'.$charts.'.xml"/>';
                $files["xl/drawings/drawing$charts.xml"] = $x.$this->drawing($o['chart']['at']);
                $files["xl/drawings/_rels/drawing$charts.xml.rels"] = $x.'<Relationships xmlns="'.$pack.'/relationships"><Relationship Id="rId1" Type="'.$rel.'/chart" Target="../charts/chart'.$charts.'.xml"/></Relationships>';
                $files["xl/charts/chart$charts.xml"] = $x.$this->chart($o['chart']);
                $types .= '<Override PartName="/xl/drawings/drawing'.$charts.'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/><Override PartName="/xl/charts/chart'.$charts.'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>';
                $parts .= '<drawing r:id="draw"/>';
            }
            if (isset($o['table']) && count($rows) > $o['table'][0]) {
                $tables++;
                [$first, $cols] = $o['table'];
                $ref = 'A'.$first.':'.self::col(count($cols) - 1).count($rows);
                $own .= '<Relationship Id="table" Type="'.$rel.'/table" Target="../tables/table'.$tables.'.xml"/>';
                $files["xl/tables/table$tables.xml"] = $x.'<table xmlns="'.$main.'" id="'.$tables.'" name="'.preg_replace('/\W/', '', $name).'" displayName="'.preg_replace('/\W/', '', $name).'" ref="'.$ref.'" totalsRowShown="0"><autoFilter ref="'.$ref.'"/><tableColumns count="'.count($cols).'">'
                    .implode('', array_map(fn ($c, $k) => '<tableColumn id="'.($k + 1).'" name="'.$this->esc($c).'"/>', $cols, array_keys($cols))).'</tableColumns><tableStyleInfo name="TableStyleLight1" showFirstColumn="0" showLastColumn="0" showRowStripes="1" showColumnStripes="0"/></table>';
                $types .= '<Override PartName="/xl/tables/table'.$tables.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.table+xml"/>';
                $parts .= '<tableParts count="1"><tablePart r:id="table"/></tableParts>';
            }
            $files["xl/worksheets/sheet$n.xml"] = $x.'<worksheet xmlns="'.$main.'" xmlns:r="'.$rel.'">'.$this->body($rows, $o, $i === 0, $links).$parts.'</worksheet>';
            if ($own) {
                $files["xl/worksheets/_rels/sheet$n.xml.rels"] = $x.'<Relationships xmlns="'.$pack.'/relationships">'.$own.'</Relationships>';
            }
            $types .= '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $list .= '<sheet name="'.$this->esc($name).'" sheetId="'.$n.'" r:id="rId'.$n.'"/>';
            $rels .= '<Relationship Id="rId'.$n.'" Type="'.$rel.'/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
            if (! empty($o['freeze'])) {
                $names .= '<definedName name="_xlnm.Print_Titles" localSheetId="'.$i.'">\''.$this->esc($name).'\'!$'.$o['freeze'].':$'.$o['freeze'].'</definedName>';
            }
        }
        $files['xl/styles.xml'] = $x.'<styleSheet xmlns="'.$main.'">'.($this->formats ? '<numFmts count="'.count($this->formats).'">'.implode('', array_map(fn ($f, $k) => '<numFmt numFmtId="'.(164 + $k).'" formatCode="'.$this->esc($f).'"/>', $this->formats, array_keys($this->formats))).'</numFmts>' : '')
            .$this->group('fonts', $this->fonts).$this->group('fills', $this->fills).$this->group('borders', $this->borders)
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'.$this->group('cellXfs', $this->xfs).'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
        $files['xl/workbook.xml'] = $x.'<workbook xmlns="'.$main.'" xmlns:r="'.$rel.'"><bookViews><workbookView xWindow="0" yWindow="0" windowWidth="28800" windowHeight="16000"/></bookViews><sheets>'.$list.'</sheets>'.($names ? "<definedNames>$names</definedNames>" : '').'<calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>';
        $files['xl/_rels/workbook.xml.rels'] = $x.'<Relationships xmlns="'.$pack.'/relationships">'.$rels.'<Relationship Id="styles" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>';
        $files['docProps/core.xml'] = $x.'<cp:coreProperties xmlns:cp="'.$pack.'/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:title>'.$this->esc($this->title).'</dc:title><dc:creator>'.$this->esc($this->author).'</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">'.gmdate('Y-m-d\TH:i:s\Z').'</dcterms:created></cp:coreProperties>';
        $files['_rels/.rels'] = $x.'<Relationships xmlns="'.$pack.'/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="'.$pack.'/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>';
        $head = ['[Content_Types].xml' => $x.'<Types xmlns="'.$pack.'/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'.$types.'</Types>'];

        return $this->zip($head + $files);
    }

    /* ---------- the parts of a sheet, in the order Excel insists on ---------- */

    private function body(array $rows, array $o, bool $first, string $links): string
    {
        $wide = max(1, ...array_map('count', $rows ?: [[1]]));
        $out = '<sheetPr>'.(isset($o['tab']) ? '<tabColor rgb="FF'.$o['tab'].'"/>' : '').'<pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:'.self::col($wide - 1).max(1, count($rows)).'"/>';
        $out .= '<sheetViews><sheetView showGridLines="0"'.($first ? ' tabSelected="1"' : '').' workbookViewId="0">'.(! empty($o['freeze']) ? '<pane ySplit="'.$o['freeze'].'" topLeftCell="A'.($o['freeze'] + 1).'" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A'.($o['freeze'] + 1).'" sqref="A'.($o['freeze'] + 1).'"/>' : '').'</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>';
        $out .= '<cols>'.implode('', array_map(fn ($w, $k) => '<col min="'.($k + 1).'" max="'.($k + 1).'" width="'.$w.'" customWidth="1"/>', $o['widths'] ?? [12], array_keys($o['widths'] ?? [12]))).'</cols><sheetData>';
        foreach (array_values($rows) as $r => $cells) {
            $tall = $o['heights'][$r + 1] ?? null;
            $out .= '<row r="'.($r + 1).'"'.($tall ? ' ht="'.$tall.'" customHeight="1"' : '').'>';
            foreach (array_values($cells) as $c => $cell) {
                $out .= $this->cell(self::col($c).($r + 1), $cell);
            }
            $out .= '</row>';
        }
        $out .= '</sheetData>';
        if (! empty($o['merge'])) {
            $out .= '<mergeCells count="'.count($o['merge']).'">'.implode('', array_map(fn ($m) => '<mergeCell ref="'.$m.'"/>', $o['merge'])).'</mergeCells>';
        }

        return $out.($links ? "<hyperlinks>$links</hyperlinks>" : '').'<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/><pageSetup paperSize="9" orientation="'.(empty($o['wide']) ? 'portrait' : 'landscape').'" fitToWidth="1" fitToHeight="0"/><headerFooter><oddFooter>&amp;L'.$this->esc(str_replace('&', '&&', $this->title)).'&amp;RPage &amp;P of &amp;N</oddFooter></headerFooter>';
    }

    private function cell(string $at, mixed $cell): string
    {
        [$v, $look] = is_array($cell) && array_is_list($cell) ? $cell + [null, ''] : [$cell, ''];
        $s = $this->look($look);
        $s = $s ? ' s="'.$s.'"' : '';
        if (is_array($v)) {
            return '<c r="'.$at.'"'.$s.(is_string($v['v']) ? ' t="str"' : '').'><f>'.$this->esc($v['f']).'</f><v>'.$this->esc((string) $v['v']).'</v></c>';
        }
        if ($v === null || $v === '') {
            return $s ? '<c r="'.$at.'"'.$s.'/>' : '';
        }

        return is_int($v) || is_float($v) ? '<c r="'.$at.'"'.$s.'><v>'.$v.'</v></c>' : '<c r="'.$at.'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.$this->esc(mb_substr((string) $v, 0, 32000)).'</t></is></c>';
    }

    private function look(string $name): int
    {
        if (isset($this->styles[$name])) {
            return $this->styles[$name];
        }
        $l = $this->looks[$name] ?? [];
        $add = function (array &$list, string $xml): int {
            $at = array_search($xml, $list, true);

            return $at === false ? array_push($list, $xml) - 1 : $at;
        };
        $font = $add($this->fonts, '<font>'.(! empty($l['bold']) ? '<b/>' : '').(! empty($l['link']) ? '<u/>' : '').'<sz val="'.($l['size'] ?? 11).'"/><color rgb="FF'.($l['color'] ?? '101010').'"/><name val="Calibri"/><family val="2"/></font>');
        $fill = isset($l['fill']) ? $add($this->fills, '<fill><patternFill patternType="solid"><fgColor rgb="FF'.$l['fill'].'"/><bgColor indexed="64"/></patternFill></fill>') : 0;
        $edge = fn ($side) => isset($l[$side]) ? '<'.$side.' style="thin"><color rgb="FF'.$l[$side].'"/></'.$side.'>' : "<$side/>";
        $border = $add($this->borders, '<border><left/><right/>'.$edge('top').$edge('bottom').'<diagonal/></border>');
        $format = isset($l['format']) ? 164 + $add($this->formats, $l['format']) : 0;
        $this->xfs[] = '<xf numFmtId="'.$format.'" fontId="'.$font.'" fillId="'.$fill.'" borderId="'.$border.'" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="'.($l['valign'] ?? 'center').'"'.(isset($l['align']) ? ' horizontal="'.$l['align'].'"' : '').(isset($l['indent']) ? ' indent="'.$l['indent'].'"' : '').(! empty($l['wrap']) ? ' wrapText="1"' : '').'/></xf>';

        return $this->styles[$name] = count($this->xfs) - 1;
    }

    private function drawing(array $at): string
    {
        [$c1, $r1, $c2, $r2] = $at;
        $a = 'http://schemas.openxmlformats.org/drawingml/2006';
        $spot = fn ($c, $r) => "<xdr:col>$c</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>$r</xdr:row><xdr:rowOff>0</xdr:rowOff>";

        return '<xdr:wsDr xmlns:xdr="'.$a.'/spreadsheetDrawing" xmlns:a="'.$a.'/main"><xdr:twoCellAnchor><xdr:from>'.$spot($c1, $r1).'</xdr:from><xdr:to>'.$spot($c2, $r2).'</xdr:to><xdr:graphicFrame macro=""><xdr:nvGraphicFramePr><xdr:cNvPr id="2" name="Chart"/><xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr><xdr:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></xdr:xfrm><a:graphic><a:graphicData uri="'.$a.'/chart"><c:chart xmlns:c="'.$a.'/chart" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:id="rId1"/></a:graphicData></a:graphic></xdr:graphicFrame><xdr:clientData/></xdr:twoCellAnchor></xdr:wsDr>';
    }

    private function chart(array $c): string
    {
        $a = 'http://schemas.openxmlformats.org/drawingml/2006';
        $ref = fn ($col) => "'".$this->esc($c['sheet'])."'!\$".self::col($col).'$'.$c['first'].':$'.self::col($col).'$'.$c['last'];
        $rows = $c['rows'];
        $points = fn ($k) => '<c:ptCount val="'.count($rows).'"/>'.implode('', array_map(fn ($r, $i) => '<c:pt idx="'.$i.'"><c:v>'.$this->esc((string) $r[$k]).'</c:v></c:pt>', $rows, array_keys($rows)));
        $text = fn ($size, $bold = 0) => '<a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="'.$size.'" b="'.$bold.'"><a:solidFill><a:srgbClr val="5A5664"/></a:solidFill></a:defRPr></a:pPr><a:endParaRPr lang="en-GB"/></a:p>';

        return '<c:chartSpace xmlns:c="'.$a.'/chart" xmlns:a="'.$a.'/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><c:roundedCorners val="0"/><c:chart><c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="1200" b="1"/></a:pPr><a:r><a:rPr lang="en-GB" sz="1200" b="1"><a:solidFill><a:srgbClr val="093160"/></a:solidFill></a:rPr><a:t>'.$this->esc($c['title']).'</a:t></a:r></a:p></c:rich></c:tx><c:overlay val="0"/></c:title><c:autoTitleDeleted val="0"/><c:plotArea><c:layout/><c:barChart><c:barDir val="col"/><c:grouping val="clustered"/><c:varyColors val="0"/><c:ser><c:idx val="0"/><c:order val="0"/><c:spPr><a:solidFill><a:srgbClr val="093160"/></a:solidFill></c:spPr><c:invertIfNegative val="0"/>'
            .'<c:dLbls><c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr><c:showLegendKey val="0"/><c:showVal val="1"/><c:showCatName val="0"/><c:showSerName val="0"/><c:showPercent val="0"/><c:showBubbleSize val="0"/></c:dLbls><c:cat><c:strRef><c:f>'.$ref($c['label']).'</c:f><c:strCache>'.$points(0).'</c:strCache></c:strRef></c:cat><c:val><c:numRef><c:f>'.$ref($c['value']).'</c:f><c:numCache><c:formatCode>General</c:formatCode>'.$points(1).'</c:numCache></c:numRef></c:val></c:ser><c:gapWidth val="60"/><c:axId val="111"/><c:axId val="112"/></c:barChart>'
            .'<c:catAx><c:axId val="111"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:delete val="0"/><c:axPos val="b"/><c:numFmt formatCode="General" sourceLinked="0"/><c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/><c:spPr><a:ln w="9525"><a:solidFill><a:srgbClr val="B9B6C2"/></a:solidFill></a:ln></c:spPr><c:txPr>'.$text(900).'</c:txPr><c:crossAx val="112"/><c:crosses val="autoZero"/><c:auto val="0"/><c:lblAlgn val="ctr"/><c:lblOffset val="100"/><c:noMultiLvlLbl val="0"/></c:catAx><c:valAx><c:axId val="112"/><c:scaling><c:orientation val="minMax"/><c:min val="0"/></c:scaling><c:delete val="1"/><c:axPos val="l"/><c:numFmt formatCode="General" sourceLinked="0"/><c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/><c:crossAx val="111"/><c:crosses val="autoZero"/></c:valAx></c:plotArea><c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/></c:chart><c:spPr><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill><a:ln><a:noFill/></a:ln></c:spPr></c:chartSpace>';
    }

    /* ---------- helpers ---------- */

    private function group(string $tag, array $items): string
    {
        return "<$tag count=\"".count($items).'">'.implode('', $items)."</$tag>";
    }

    private function esc(string $s): string
    {
        return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** 0 is A, 26 is AA. */
    public static function col(int $i): string
    {
        return ($i >= 26 ? self::col(intdiv($i, 26) - 1) : '').chr(65 + $i % 26);
    }

    private function zip(array $files): string
    {
        $body = $index = '';
        [$d, $t] = [((int) gmdate('Y') - 1980) << 9 | (int) gmdate('n') << 5 | (int) gmdate('j'), (int) gmdate('G') << 11 | (int) gmdate('i') << 5];
        foreach ($files as $name => $data) {
            $small = gzdeflate($data, 6);
            $info = pack('vvvvvVVVvv', 20, 0x0800, 8, $t, $d, crc32($data), strlen($small), strlen($data), strlen($name), 0);
            $index .= "PK\x01\x02".pack('v', 20).$info.pack('vvvVV', 0, 0, 0, 0, strlen($body)).$name;
            $body .= "PK\x03\x04".$info.$name.$small;
        }

        return $body.$index."PK\x05\x06".pack('vvvvVVv', 0, 0, count($files), count($files), strlen($index), strlen($body), 0);
    }
}

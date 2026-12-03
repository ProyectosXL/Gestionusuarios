<?php
namespace GestionUsuarios\Services;

use ZipArchive;
use Exception;

class ExcelEquiposExporter {

    private static function xmlEscape($val): string {
        $str = (string)($val ?? '');
        $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $str);
        return htmlspecialchars($str, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function colLetter(int $index): string {
        $letter = '';
        while ($index > 0) {
            $rem = ($index - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $index = intdiv($index - 1, 26);
        }
        return $letter;
    }

    private static function cellStr(int $col, int $row, $value, int $style = 4): string {
        $ref = self::colLetter($col) . $row;
        $txt = self::xmlEscape($value);
        return '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . $txt . '</t></is></c>';
    }

    private static function cellNum(int $col, int $row, $value, int $style = 6): string {
        $ref = self::colLetter($col) . $row;
        if ($value === null || $value === '' || !is_numeric($value)) {
            return '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t>-</t></is></c>';
        }
        return '<c r="' . $ref . '" s="' . $style . '"><v>' . (0 + $value) . '</v></c>';
    }

    private static function buildStylesXml(): string {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
            '<fonts count="7">' .
                '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>' . // 0: normal
                '<font><b/><sz val="13"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>' . // 1: title
                '<font><i/><sz val="9"/><color rgb="FF475569"/><name val="Calibri"/></font>' . // 2: subtitle
                '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>' . // 3: table header
                '<font><b/><sz val="10"/><color rgb="FF312E81"/><name val="Calibri"/></font>' . // 4: bold indigo (team / leader)
                '<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>' . // 5: bold dark (totals)
                '<font><b/><sz val="10"/><color rgb="FF065F46"/><name val="Calibri"/></font>' . // 6: bold emerald (activo)
            '</fonts>' .
            '<fills count="9">' .
                '<fill><patternFill patternType="none"/></fill>' . // 0: mandatory
                '<fill><patternFill patternType="gray125"/></fill>' . // 1: mandatory
                '<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/><bgColor indexed="64"/></patternFill></fill>' . // 2: dark slate title
                '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill>' . // 3: light slate subtitle
                '<fill><patternFill patternType="solid"><fgColor rgb="FF3730A3"/><bgColor indexed="64"/></patternFill></fill>' . // 4: indigo header
                '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor indexed="64"/></patternFill></fill>' . // 5: zebra
                '<fill><patternFill patternType="solid"><fgColor rgb="FFEEF2FF"/><bgColor indexed="64"/></patternFill></fill>' . // 6: soft indigo highlight
                '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill>' . // 7: totals gray
                '<fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/><bgColor indexed="64"/></patternFill></fill>' . // 8: soft emerald
            '</fills>' .
            '<borders count="3">' .
                '<border><left/><right/><top/><bottom/><diagonal/></border>' . // 0: none
                '<border>' .
                    '<left style="thin"><color rgb="FFCBD5E1"/></left>' .
                    '<right style="thin"><color rgb="FFCBD5E1"/></right>' .
                    '<top style="thin"><color rgb="FFCBD5E1"/></top>' .
                    '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>' .
                    '<diagonal/>' .
                '</border>' . // 1: thin grid
                '<border>' .
                    '<left style="thin"><color rgb="FF94A3B8"/></left>' .
                    '<right style="thin"><color rgb="FF94A3B8"/></right>' .
                    '<top style="medium"><color rgb="FF3730A3"/></top>' .
                    '<bottom style="double"><color rgb="FF3730A3"/></bottom>' .
                    '<diagonal/>' .
                '</border>' . // 2: total border
            '</borders>' .
            '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
            '<cellXfs count="15">' .
                '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' . // 0: default
                '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' . // 1: Title
                '<xf numFmtId="0" fontId="2" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' . // 2: Subtitle
                '<xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' . // 3: Header
                '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' . // 4: Data text
                '<xf numFmtId="0" fontId="0" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' . // 5: Data text zebra
                '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' . // 6: Data center/num
                '<xf numFmtId="0" fontId="0" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' . // 7: Data center/num zebra
                '<xf numFmtId="0" fontId="4" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' . // 8: Bold indigo left (Equipo / Líder)
                '<xf numFmtId="0" fontId="5" fillId="7" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' . // 9: Total label
                '<xf numFmtId="0" fontId="5" fillId="7" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' . // 10: Total number
                '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>' . // 11: Wrap text
                '<xf numFmtId="0" fontId="0" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>' . // 12: Wrap text zebra
                '<xf numFmtId="0" fontId="6" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' . // 13: Badge Activo
                '<xf numFmtId="0" fontId="4" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' . // 14: Badge LIDER centered
            '</cellXfs>' .
            '</styleSheet>';
    }

    private static function buildSheetResumen(array $equipos, string $busqueda = ''): string {
        $totalEquipos = count($equipos);
        $totalIntegrantes = 0;
        foreach ($equipos as $eq) {
            $totalIntegrantes += count($eq['miembros'] ?? []);
        }

        $fechaGen = date('d/m/Y H:i');
        $subtitulo = "Generado el {$fechaGen} · Total: {$totalEquipos} equipo(s) · {$totalIntegrantes} integrante(s)";
        if ($busqueda !== '') {
            $subtitulo .= " · Filtro aplicado: \"{$busqueda}\"";
        }

        $headers = [
            'Equipo de Trabajo',
            'Descripción',
            'Sector General',
            'Líder / Jefe de Equipo',
            'Legajo Líder',
            'Gerente Validador',
            'Legajo Gerente',
            'Cant. Integrantes',
            'Ámbito',
            'Estado',
            'Integrantes (Resumen)',
        ];
        $widths = [24, 28, 24, 24, 13, 24, 15, 16, 12, 11, 60];
        $lastCol = self::colLetter(count($headers));

        $colsXml = '<cols>';
        foreach ($widths as $i => $w) {
            $c = $i + 1;
            $colsXml .= '<col min="' . $c . '" max="' . $c . '" width="' . $w . '" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $rowsXml = '';
        // Fila 1: Título
        $rowsXml .= '<row r="1" ht="28" customHeight="1">' . self::cellStr(1, 1, 'XL EXTRA LARGE · Resumen de Equipos de Trabajo & Liderazgos', 1) . '</row>';
        // Fila 2: Subtítulo
        $rowsXml .= '<row r="2" ht="20" customHeight="1">' . self::cellStr(1, 2, $subtitulo, 2) . '</row>';
        // Fila 3: Separador
        $rowsXml .= '<row r="3" ht="8" customHeight="1"/>';
        // Fila 4: Encabezados
        $rowsXml .= '<row r="4" ht="24" customHeight="1">';
        foreach ($headers as $i => $h) {
            $rowsXml .= self::cellStr($i + 1, 4, $h, 3);
        }
        $rowsXml .= '</row>';

        $rowNum = 5;
        foreach ($equipos as $idx => $eq) {
            $zebra = ($idx % 2 === 1);
            $sTxt = $zebra ? 5 : 4;
            $sCtr = $zebra ? 7 : 6;
            $sWrap = $zebra ? 12 : 11;

            $miembros = $eq['miembros'] ?? [];
            $cantM = count($miembros);
            $listaNombres = [];
            foreach ($miembros as $m) {
                $nom = trim((string)($m['nombre_completo'] ?: $m['username'] ?: ('Legajo #' . ($m['legajo'] ?? ''))));
                $esLider = strtoupper(trim((string)($m['rol_en_equipo'] ?? ''))) === 'LIDER';
                $listaNombres[] = $esLider ? ($nom . ' [Líder]') : $nom;
            }
            $resumenIntegrantes = !empty($listaNombres) ? implode(' · ', $listaNombres) : 'Sin integrantes asignados';
            $altura = max(21, min(95, (int)(ceil(mb_strlen($resumenIntegrantes, 'UTF-8') / 58) * 15 + 6)));

            $estadoTxt = !empty($eq['activo']) ? 'Activo' : 'Inactivo';
            $estadoStyle = !empty($eq['activo']) ? 13 : $sCtr;

            $rowsXml .= '<row r="' . $rowNum . '" ht="' . $altura . '" customHeight="1">';
            $rowsXml .= self::cellStr(1, $rowNum, $eq['nombre'] ?? '', 8);
            $rowsXml .= self::cellStr(2, $rowNum, $eq['descripcion'] ?? '', $sTxt);
            $rowsXml .= self::cellStr(3, $rowNum, $eq['sector_nombre'] ?? 'Sin Sector', $sTxt);
            $rowsXml .= self::cellStr(4, $rowNum, $eq['lider_nombre'] ?? 'Sin Líder Asignado', $sTxt);
            $rowsXml .= self::cellNum(5, $rowNum, $eq['lider_legajo'] ?? null, $sCtr);
            $rowsXml .= self::cellStr(6, $rowNum, $eq['gerente_nombre'] ?? 'Sin Gerente', $sTxt);
            $rowsXml .= self::cellNum(7, $rowNum, $eq['gerente_legajo'] ?? null, $sCtr);
            $rowsXml .= self::cellNum(8, $rowNum, $cantM, $sCtr);
            $rowsXml .= self::cellStr(9, $rowNum, $eq['tipo_flujo'] ?: 'CENTRAL', $sCtr);
            $rowsXml .= self::cellStr(10, $rowNum, $estadoTxt, $estadoStyle);
            $rowsXml .= self::cellStr(11, $rowNum, $resumenIntegrantes, $sWrap);
            $rowsXml .= '</row>';
            $rowNum++;
        }

        // Fila Total
        $rowsXml .= '<row r="' . $rowNum . '" ht="23" customHeight="1">';
        $rowsXml .= self::cellStr(1, $rowNum, "TOTAL GENERAL ({$totalEquipos} equipos)", 9);
        for ($c = 2; $c <= 7; $c++) {
            $rowsXml .= self::cellStr($c, $rowNum, '', 9);
        }
        $rowsXml .= self::cellNum(8, $rowNum, $totalIntegrantes, 10);
        for ($c = 9; $c <= 11; $c++) {
            $rowsXml .= self::cellStr($c, $rowNum, '', 9);
        }
        $rowsXml .= '</row>';

        $lastDataRow = max(4, $rowNum - 1);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
            '<sheetViews><sheetView tabSelected="1" workbookViewId="0">' .
                '<pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/>' .
            '</sheetView></sheetViews>' .
            '<sheetFormatPr defaultRowHeight="20"/>' .
            $colsXml .
            '<sheetData>' . $rowsXml . '</sheetData>' .
            '<autoFilter ref="A4:' . $lastCol . $lastDataRow . '"/>' .
            '<mergeCells count="2">' .
                '<mergeCell ref="A1:' . $lastCol . '1"/>' .
                '<mergeCell ref="A2:' . $lastCol . '2"/>' .
            '</mergeCells>' .
            '</worksheet>';
    }

    private static function buildSheetApertura(array $equipos, string $busqueda = ''): string {
        $totalEquipos = count($equipos);
        $totalIntegrantes = 0;
        foreach ($equipos as $eq) {
            $totalIntegrantes += count($eq['miembros'] ?? []);
        }

        $fechaGen = date('d/m/Y H:i');
        $subtitulo = "Generado el {$fechaGen} · Apertura detallada de {$totalEquipos} equipo(s) y {$totalIntegrantes} integrante(s)";
        if ($busqueda !== '') {
            $subtitulo .= " · Filtro aplicado: \"{$busqueda}\"";
        }

        $headers = [
            'Sector General',
            'Equipo de Trabajo',
            'Líder / Jefe de Equipo',
            'Gerente Validador',
            'Ámbito',
            'Estado Equipo',
            'Legajo',
            'Integrante (Nombre Completo)',
            'Usuario',
            'Email',
            'Rol en Equipo',
            'Puesto / Rol Sistema',
            'Subsector',
        ];
        $widths = [24, 24, 23, 23, 12, 13, 11, 28, 22, 30, 14, 26, 24];
        $lastCol = self::colLetter(count($headers));

        $colsXml = '<cols>';
        foreach ($widths as $i => $w) {
            $c = $i + 1;
            $colsXml .= '<col min="' . $c . '" max="' . $c . '" width="' . $w . '" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        $rowsXml = '';
        $rowsXml .= '<row r="1" ht="28" customHeight="1">' . self::cellStr(1, 1, 'XL EXTRA LARGE · Apertura por Equipo de Trabajo e Integrantes', 1) . '</row>';
        $rowsXml .= '<row r="2" ht="20" customHeight="1">' . self::cellStr(1, 2, $subtitulo, 2) . '</row>';
        $rowsXml .= '<row r="3" ht="8" customHeight="1"/>';
        $rowsXml .= '<row r="4" ht="24" customHeight="1">';
        foreach ($headers as $i => $h) {
            $rowsXml .= self::cellStr($i + 1, 4, $h, 3);
        }
        $rowsXml .= '</row>';

        $rowNum = 5;
        foreach ($equipos as $eqIdx => $eq) {
            // Alternar fondo suave por bloque de equipo para lectura inmediata
            $zebraEquipo = ($eqIdx % 2 === 1);
            $sTxt = $zebraEquipo ? 5 : 4;
            $sCtr = $zebraEquipo ? 7 : 6;

            $sector = $eq['sector_nombre'] ?? 'Sin Sector';
            $eqNombre = $eq['nombre'] ?? '';
            $liderNom = $eq['lider_nombre'] ?? 'Sin Líder';
            $gerenteNom = $eq['gerente_nombre'] ?? 'Sin Gerente';
            $ambito = $eq['tipo_flujo'] ?: 'CENTRAL';
            $estadoEq = !empty($eq['activo']) ? 'Activo' : 'Inactivo';
            $estadoStyle = !empty($eq['activo']) ? 13 : $sCtr;

            $miembros = $eq['miembros'] ?? [];
            if (empty($miembros)) {
                $rowsXml .= '<row r="' . $rowNum . '" ht="20" customHeight="1">';
                $rowsXml .= self::cellStr(1, $rowNum, $sector, $sTxt);
                $rowsXml .= self::cellStr(2, $rowNum, $eqNombre, 8);
                $rowsXml .= self::cellStr(3, $rowNum, $liderNom, $sTxt);
                $rowsXml .= self::cellStr(4, $rowNum, $gerenteNom, $sTxt);
                $rowsXml .= self::cellStr(5, $rowNum, $ambito, $sCtr);
                $rowsXml .= self::cellStr(6, $rowNum, $estadoEq, $estadoStyle);
                $rowsXml .= self::cellStr(7, $rowNum, '-', $sCtr);
                $rowsXml .= self::cellStr(8, $rowNum, 'Sin integrantes asignados', $sTxt);
                $rowsXml .= self::cellStr(9, $rowNum, '', $sTxt);
                $rowsXml .= self::cellStr(10, $rowNum, '', $sTxt);
                $rowsXml .= self::cellStr(11, $rowNum, '-', $sCtr);
                $rowsXml .= self::cellStr(12, $rowNum, '', $sTxt);
                $rowsXml .= self::cellStr(13, $rowNum, '', $sTxt);
                $rowsXml .= '</row>';
                $rowNum++;
                continue;
            }

            foreach ($miembros as $m) {
                $rolEq = strtoupper(trim((string)($m['rol_en_equipo'] ?? 'MIEMBRO')));
                $esLider = ($rolEq === 'LIDER');
                $rolLabel = $esLider ? 'LÍDER' : 'MIEMBRO';
                $rolStyle = $esLider ? 14 : $sCtr;
                $nomInt = trim((string)($m['nombre_completo'] ?: $m['username'] ?: ('Legajo #' . ($m['legajo'] ?? ''))));

                $rowsXml .= '<row r="' . $rowNum . '" ht="20" customHeight="1">';
                $rowsXml .= self::cellStr(1, $rowNum, $sector, $sTxt);
                $rowsXml .= self::cellStr(2, $rowNum, $eqNombre, 8);
                $rowsXml .= self::cellStr(3, $rowNum, $liderNom, $sTxt);
                $rowsXml .= self::cellStr(4, $rowNum, $gerenteNom, $sTxt);
                $rowsXml .= self::cellStr(5, $rowNum, $ambito, $sCtr);
                $rowsXml .= self::cellStr(6, $rowNum, $estadoEq, $estadoStyle);
                $rowsXml .= self::cellNum(7, $rowNum, $m['legajo'] ?? null, $sCtr);
                $rowsXml .= self::cellStr(8, $rowNum, $nomInt, $esLider ? 8 : $sTxt);
                $rowsXml .= self::cellStr(9, $rowNum, $m['username'] ?? '', $sTxt);
                $rowsXml .= self::cellStr(10, $rowNum, $m['email'] ?? '', $sTxt);
                $rowsXml .= self::cellStr(11, $rowNum, $rolLabel, $rolStyle);
                $rowsXml .= self::cellStr(12, $rowNum, $m['rol_nombre'] ?? '', $sTxt);
                $rowsXml .= self::cellStr(13, $rowNum, $m['subsector_nombre'] ?? '', $sTxt);
                $rowsXml .= '</row>';
                $rowNum++;
            }
        }

        // Fila Total al pie
        $rowsXml .= '<row r="' . $rowNum . '" ht="23" customHeight="1">';
        $rowsXml .= self::cellStr(1, $rowNum, "TOTAL INTEGRANTES: {$totalIntegrantes} (en {$totalEquipos} equipos)", 9);
        for ($c = 2; $c <= count($headers); $c++) {
            $rowsXml .= self::cellStr($c, $rowNum, '', 9);
        }
        $rowsXml .= '</row>';

        $lastDataRow = max(4, $rowNum - 1);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
            '<sheetViews><sheetView workbookViewId="0">' .
                '<pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/>' .
            '</sheetView></sheetViews>' .
            '<sheetFormatPr defaultRowHeight="20"/>' .
            $colsXml .
            '<sheetData>' . $rowsXml . '</sheetData>' .
            '<autoFilter ref="A4:' . $lastCol . $lastDataRow . '"/>' .
            '<mergeCells count="2">' .
                '<mergeCell ref="A1:' . $lastCol . '1"/>' .
                '<mergeCell ref="A2:' . $lastCol . '2"/>' .
            '</mergeCells>' .
            '</worksheet>';
    }

    public static function generarBytes(array $equipos, string $busqueda = ''): string {
        if (!class_exists('ZipArchive')) {
            throw new Exception('La extensión ZipArchive de PHP no está disponible para generar archivos XLSX.');
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'xl_equipos_');
        if ($tmpFile === false) {
            throw new Exception('No se pudo crear archivo temporal para la exportación Excel.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new Exception('No se pudo inicializar el paquete XLSX.');
        }

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' .
                '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
                '<Default Extension="xml" ContentType="application/xml"/>' .
                '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
                '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' .
                '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
                '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
            '</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
                '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
            '</Relationships>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' .
                '<sheets>' .
                    '<sheet name="Resumen por Equipo" sheetId="1" r:id="rId1"/>' .
                    '<sheet name="Apertura por Integrantes" sheetId="2" r:id="rId2"/>' .
                '</sheets>' .
            '</workbook>';

        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' .
                '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
                '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>' .
                '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' .
            '</Relationships>';

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
        $zip->addFromString('xl/styles.xml', self::buildStylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::buildSheetResumen($equipos, $busqueda));
        $zip->addFromString('xl/worksheets/sheet2.xml', self::buildSheetApertura($equipos, $busqueda));
        $zip->close();

        $bytes = file_get_contents($tmpFile);
        @unlink($tmpFile);

        if ($bytes === false) {
            throw new Exception('Error al leer el archivo XLSX generado.');
        }
        return $bytes;
    }

    public static function descargar(array $equipos, string $busqueda = ''): void {
        $bytes = self::generarBytes($equipos, $busqueda);
        $filename = 'Equipos_de_Trabajo_XL_' . date('Y-m-d_His') . '.xlsx';

        if (ob_get_length()) {
            @ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: max-age=0');
        header('Pragma: public');
        echo $bytes;
        exit;
    }
}

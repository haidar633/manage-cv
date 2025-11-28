<?php
namespace App\Services\Exporter;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use ZipArchive;

class CvExporter
{
    private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const NS_XML = 'http://www.w3.org/XML/1998/namespace';

    private const HEADING_ORDER = [
        'Summary',
        'Experience',
        'Education',
        'Certificates & Courses',
        'Skills & Expertise',
        'Languages',
    ];

    public function make(array $data, ?string $targetDir = null, string $format = 'docx', ?string $fileName = null): string
    {
        $targetDir = $targetDir ?: storage_path('app/exports/' . date('Ymd'));
        @mkdir($targetDir, 0775, true);

        $fields = [
            'full_name'   => $this->sanitize($data['full_name'] ?? ''),
            'headline'    => $this->sanitize($data['headline'] ?? ''),
            'address'     => $this->sanitize($data['address'] ?? ''),
            'phone'       => $this->sanitize($data['phone'] ?? ''),
            'email'       => $this->sanitize($data['email'] ?? ''),
            'linkedin'    => $this->sanitize($data['linkedin'] ?? ''),
            'website'     => $this->sanitize($data['website'] ?? ''),
            'nationality' => $this->sanitize($data['nationality'] ?? ''),
            'visa'        => $this->sanitize($data['visa'] ?? ''),
            'summary'     => $this->sanitize($data['summary'] ?? '', keepLineBreaks: true),
        ];

        $lists = [
            'experience'   => $this->sanitizeArray($data['experience'] ?? []),
            'education'    => $this->sanitizeArray($data['education'] ?? []),
            'certificates' => $this->sanitizeArray($data['certificates'] ?? ($data['courses'] ?? [])),
            'skills'       => $this->sanitizeArray($data['skills'] ?? []),
            'languages'    => $this->sanitizeArray($data['languages'] ?? []),
        ];

        if ($fileName) {
            $docxPath = $this->buildFromProvidedName($targetDir, $fileName);
        } else {
            $fileBase = $this->buildFileBaseName($fields['full_name'] ?: 'CV');
            $docxPath = $this->buildUniquePath($targetDir, $fileBase);
        }

        $templatePath = resource_path('cv/template CV.docx');
        if (!is_file($templatePath)) {
            throw new \RuntimeException('CV template not found at resources/cv/template CV.docx');
        }

        if (is_file($docxPath) && !@unlink($docxPath)) {
            throw new \RuntimeException("Unable to replace existing CV at {$docxPath}");
        }

        if (!@copy($templatePath, $docxPath)) {
            throw new \RuntimeException("Unable to copy CV template to {$docxPath}");
        }

        $this->fillDocxTemplate($docxPath, $fields, $lists);

        return $docxPath;
    }

    private function fillDocxTemplate(string $docxPath, array $fields, array $lists): void
    {
        $zip = new ZipArchive();
        if ($zip->open($docxPath) !== true) {
            throw new \RuntimeException("Unable to open generated DOCX: {$docxPath}");
        }

        $xml = $zip->getFromName('word/document.xml');
        if ($xml === false) {
            $zip->close();
            throw new \RuntimeException('Unable to read word/document.xml from template copy.');
        }

        $dom = new DOMDocument();
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = false;
        $dom->loadXML($xml);

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::NS_W);

        $this->updateHeader($dom, $xpath, $fields);
        $this->updateSummary($dom, $xpath, $fields['summary']);
        $this->updateBulletSection($dom, $xpath, 'Experience', $lists['experience']);
        $this->updateBulletSection($dom, $xpath, 'Education', $lists['education']);
        $this->updateCertificates($dom, $xpath, $lists['certificates']);
        $this->updateSkills($dom, $xpath, $lists['skills']);
        $this->updateLanguages($dom, $xpath, $lists['languages']);

        $zip->addFromString('word/document.xml', $dom->saveXML());
        $zip->close();
    }

    private function updateHeader(DOMDocument $dom, DOMXPath $xpath, array $fields): void
    {
        $centeredParas = $xpath->query('//w:body/w:p[w:pPr/w:jc[@w:val="center"]]');
        if ($centeredParas->length === 0) {
            return;
        }

        if ($centeredParas->length >= 1) {
            $fullName = $fields['full_name'] !== '' ? mb_strtoupper($fields['full_name']) : ' ';
            $this->setParagraphText($dom, $centeredParas->item(0), $fullName);
        }

        if ($centeredParas->length >= 2) {
            $headline = $fields['headline'] !== '' ? $fields['headline'] : 'Curriculum Vitae';
            $this->setParagraphText($dom, $centeredParas->item(1), $headline);
        }

        $line1Segments = array_filter([
            $this->formatSegment('Address', $fields['address']),
            $this->formatSegment('Phone', $fields['phone']),
        ]);
        if ($centeredParas->length >= 3) {
            if (!empty($line1Segments)) {
                $this->setParagraphText($dom, $centeredParas->item(2), implode('  |  ', $line1Segments));
            } else {
                $this->removeNode($centeredParas->item(2));
            }
        }

        $line2Segments = array_filter([
            $this->formatSegment('Email', $fields['email']),
            $this->formatSegment('LinkedIn', $fields['linkedin']),
            $this->formatSegment('Website', $fields['website']),
            $this->formatSegment('Nationality', $fields['nationality']),
            $this->formatSegment('Visa', $fields['visa']),
        ]);
        if ($centeredParas->length >= 4) {
            if (!empty($line2Segments)) {
                $this->setParagraphText($dom, $centeredParas->item(3), implode('  |  ', $line2Segments));
            } else {
                $this->removeNode($centeredParas->item(3));
            }
        }
    }

    private function updateSummary(DOMDocument $dom, DOMXPath $xpath, string $summary): void
    {
        $heading = $this->findHeading($xpath, 'Summary');
        if (!$heading) {
            return;
        }

        $paragraph = $this->findNextParagraph($heading);
        if ($summary === '') {
            if ($paragraph) {
                $this->removeNode($paragraph);
            }
            $this->removeNode($heading);
            return;
        }

        if (!$paragraph) {
            $paragraph = $this->createParagraph($dom);
            $heading->parentNode->insertBefore($paragraph, $this->findNextHeadingNode($heading));
        }

        $this->setParagraphText($dom, $paragraph, $summary);
    }

    private function updateBulletSection(
        DOMDocument $dom,
        DOMXPath $xpath,
        string $title,
        array $items
    ): void {
        $heading = $this->findHeading($xpath, $title);
        if (!$heading) {
            return;
        }

        $endNode = $this->findNextHeadingNode($heading);
        $this->clearBetween($heading, $endNode);

        if (empty($items)) {
            $this->removeNode($heading);
            return;
        }

        foreach ($items as $item) {
            $paragraph = $this->createBulletParagraph($dom, $item);
            $heading->parentNode->insertBefore($paragraph, $endNode);
        }
    }

    private function updateCertificates(DOMDocument $dom, DOMXPath $xpath, array $items): void
    {
        $headings = $this->findAllHeadings($xpath, 'Certificates');
        if (empty($headings)) {
            return;
        }

        $primary = array_shift($headings);
        foreach ($headings as $extra) {
            $this->removeNode($extra);
        }

        $endNode = $this->findNextHeadingNode($primary);
        $this->clearBetween($primary, $endNode);

        if (empty($items)) {
            $this->removeNode($primary);
            return;
        }

        foreach ($items as $item) {
            $paragraph = $this->createBulletParagraph($dom, $item);
            $primary->parentNode->insertBefore($paragraph, $endNode);
        }
    }

    private function updateSkills(DOMDocument $dom, DOMXPath $xpath, array $skills): void
    {
        $heading = $this->findHeading($xpath, 'Skills & Expertise');
        if (!$heading) {
            return;
        }

        $table = $this->findNextTable($heading);
        if (empty($skills)) {
            if ($table) {
                $this->removeNode($table);
            }
            $this->removeNode($heading);
            return;
        }

        if (!$table) {
            $table = $this->createSkillsTable($dom);
            $heading->parentNode->insertBefore($table, $this->findNextHeadingNode($heading));
        }

        $columns = $this->splitIntoColumns($skills, 2);
        $cells = $table->getElementsByTagNameNS(self::NS_W, 'tc');
        for ($i = 0; $i < min($cells->length, 2); $i++) {
            $cell = $cells->item($i);
            $this->populateTableCell($dom, $cell, $columns[$i] ?? []);
        }
    }

    private function updateLanguages(DOMDocument $dom, DOMXPath $xpath, array $languages): void
    {
        $heading = $this->findHeading($xpath, 'Languages');
        if (!$heading) {
            return;
        }

        $paragraph = $this->findNextParagraph($heading);
        if (empty($languages)) {
            if ($paragraph) {
                $this->removeNode($paragraph);
            }
            $this->removeNode($heading);
            return;
        }

        // Format languages as "Language: value | Language: value" according to template
        $formattedLanguages = [];
        foreach ($languages as $lang) {
            $lang = trim($lang);
            if ($lang === '') continue;
            
            // If already in "Language: value" format, use as is
            if (preg_match('/^([^:]+):\s*(.+)$/', $lang, $match)) {
                $formattedLanguages[] = trim($match[1]) . ': ' . trim($match[2]);
            } 
            // If in "Language (proficiency)" format, convert to "Language: proficiency"
            elseif (preg_match('/^([^(]+)\s*\(([^)]+)\)$/', $lang, $match)) {
                $formattedLanguages[] = trim($match[1]) . ': ' . trim($match[2]);
            }
            // If just language name, add default value "0" or proficiency
            else {
                // Try to extract proficiency if it exists
                if (preg_match('/^(.+?)\s+(fluent|native|proficient|basic|intermediate|advanced)$/i', $lang, $match)) {
                    $formattedLanguages[] = trim($match[1]) . ': ' . ucfirst(strtolower($match[2]));
                } else {
                    $formattedLanguages[] = $lang . ': 0';
                }
            }
        }

        $line = implode(' | ', $formattedLanguages);
        if ($paragraph) {
            $this->setParagraphText($dom, $paragraph, $line);
        } else {
            $paragraph = $this->createParagraph($dom);
            $this->setParagraphText($dom, $paragraph, $line);
            $heading->parentNode->insertBefore($paragraph, $this->findNextHeadingNode($heading));
        }
    }

    private function findHeading(DOMXPath $xpath, string $title): ?DOMElement
    {
        $paragraphs = $xpath->query('//w:p[w:pPr/w:pBdr]');
        foreach ($paragraphs as $paragraph) {
            $text = trim($this->extractText($paragraph));
            if (strcasecmp($text, $title) === 0) {
                return $paragraph;
            }
        }
        return null;
    }

    /**
     * @return DOMElement[]
     */
    private function findAllHeadings(DOMXPath $xpath, string $contains): array
    {
        $matches = [];
        $paragraphs = $xpath->query('//w:p[w:pPr/w:pBdr]');
        foreach ($paragraphs as $paragraph) {
            $text = trim($this->extractText($paragraph));
            if (stripos($text, $contains) !== false) {
                $matches[] = $paragraph;
            }
        }
        return $matches;
    }

    private function findNextHeadingNode(DOMElement $reference): ?DOMNode
    {
        $node = $reference->nextSibling;
        while ($node) {
            if ($node->nodeType === XML_ELEMENT_NODE && $node->namespaceURI === self::NS_W) {
                $element = $node;
                if ($element->localName === 'p') {
                    $text = trim($this->extractText($element));
                    if (in_array($text, self::HEADING_ORDER, true)) {
                        return $element;
                    }
                }
                if ($element->localName === 'sectPr') {
                    return $element;
                }
            }
            $node = $node->nextSibling;
        }
        return null;
    }

    private function findNextParagraph(DOMElement $reference): ?DOMElement
    {
        $node = $reference->nextSibling;
        while ($node) {
            if ($node->nodeType === XML_ELEMENT_NODE && $node->namespaceURI === self::NS_W && $node->localName === 'p') {
                return $node;
            }
            $node = $node->nextSibling;
        }
        return null;
    }

    private function findNextTable(DOMElement $reference): ?DOMElement
    {
        $node = $reference->nextSibling;
        while ($node) {
            if ($node->nodeType === XML_ELEMENT_NODE && $node->namespaceURI === self::NS_W && $node->localName === 'tbl') {
                return $node;
            }
            if ($node->nodeType === XML_ELEMENT_NODE && $node->namespaceURI === self::NS_W && $node->localName === 'p') {
                break;
            }
            $node = $node->nextSibling;
        }
        return null;
    }

    private function clearBetween(DOMElement $start, ?DOMNode $end): void
    {
        $parent = $start->parentNode;
        for ($node = $start->nextSibling; $node && $node !== $end;) {
            $next = $node->nextSibling;
            $parent->removeChild($node);
            $node = $next;
        }
    }

    private function removeNode(?DOMNode $node): void
    {
        if ($node && $node->parentNode) {
            $node->parentNode->removeChild($node);
        }
    }

    private function createParagraph(DOMDocument $dom): DOMElement
    {
        $p = $dom->createElementNS(self::NS_W, 'w:p');
        $pPr = $dom->createElementNS(self::NS_W, 'w:pPr');
        $spacing = $dom->createElementNS(self::NS_W, 'w:spacing');
        $spacing->setAttributeNS(self::NS_W, 'w:line', '240');
        $spacing->setAttributeNS(self::NS_W, 'w:lineRule', 'auto');
        $pPr->appendChild($spacing);
        $p->appendChild($pPr);
        return $p;
    }

    private function createBulletParagraph(DOMDocument $dom, string $text): DOMElement
    {
        // Remove existing bullet points and leading whitespace to avoid double bullets
        $text = preg_replace('/^[\s•\-\*\+\.]+\s*/u', '', trim($text));
        $text = preg_replace('/^\d+[\.\)]\s*/u', '', $text); // Remove numbered bullets
        $text = trim($text);
        
        // If text is empty after cleaning, use a space to avoid empty bullet
        if ($text === '') {
            $text = ' ';
        }
        
        $p = $dom->createElementNS(self::NS_W, 'w:p');

        $pPr = $dom->createElementNS(self::NS_W, 'w:pPr');
        $p->appendChild($pPr);

        $pStyle = $dom->createElementNS(self::NS_W, 'w:pStyle');
        $pStyle->setAttributeNS(self::NS_W, 'w:val', 'ListParagraph');
        $pPr->appendChild($pStyle);

        $numPr = $dom->createElementNS(self::NS_W, 'w:numPr');
        $ilvl = $dom->createElementNS(self::NS_W, 'w:ilvl');
        $ilvl->setAttributeNS(self::NS_W, 'w:val', '0');
        $numPr->appendChild($ilvl);
        $numId = $dom->createElementNS(self::NS_W, 'w:numId');
        $numId->setAttributeNS(self::NS_W, 'w:val', '16');
        $numPr->appendChild($numId);
        $pPr->appendChild($numPr);

        $spacing = $dom->createElementNS(self::NS_W, 'w:spacing');
        $spacing->setAttributeNS(self::NS_W, 'w:line', '240');
        $spacing->setAttributeNS(self::NS_W, 'w:lineRule', 'auto');
        $pPr->appendChild($spacing);

        $jc = $dom->createElementNS(self::NS_W, 'w:jc');
        $jc->setAttributeNS(self::NS_W, 'w:val', 'both');
        $pPr->appendChild($jc);

        $r = $dom->createElementNS(self::NS_W, 'w:r');
        $p->appendChild($r);

        $rPr = $dom->createElementNS(self::NS_W, 'w:rPr');
        $rFonts = $dom->createElementNS(self::NS_W, 'w:rFonts');
        $rFonts->setAttributeNS(self::NS_W, 'w:eastAsia', 'Times New Roman');
        $rPr->appendChild($rFonts);
        $r->appendChild($rPr);

        $this->appendTextWithBreaks($dom, $r, $text);

        return $p;
    }

    private function createSkillsTable(DOMDocument $dom): DOMElement
    {
        $tbl = $dom->createElementNS(self::NS_W, 'w:tbl');

        $tblPr = $dom->createElementNS(self::NS_W, 'w:tblPr');
        $tblStyle = $dom->createElementNS(self::NS_W, 'w:tblStyle');
        $tblStyle->setAttributeNS(self::NS_W, 'w:val', 'TableGrid1');
        $tblPr->appendChild($tblStyle);

        $tblW = $dom->createElementNS(self::NS_W, 'w:tblW');
        $tblW->setAttributeNS(self::NS_W, 'w:w', '10811');
        $tblW->setAttributeNS(self::NS_W, 'w:type', 'dxa');
        $tblPr->appendChild($tblW);

        $tblBorders = $dom->createElementNS(self::NS_W, 'w:tblBorders');
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $border) {
            $el = $dom->createElementNS(self::NS_W, 'w:' . $border);
            $el->setAttributeNS(self::NS_W, 'w:val', 'none');
            $el->setAttributeNS(self::NS_W, 'w:sz', '0');
            $el->setAttributeNS(self::NS_W, 'w:space', '0');
            $el->setAttributeNS(self::NS_W, 'w:color', 'auto');
            $tblBorders->appendChild($el);
        }
        $tblPr->appendChild($tblBorders);

        $tblLook = $dom->createElementNS(self::NS_W, 'w:tblLook');
        $tblLook->setAttributeNS(self::NS_W, 'w:val', '04A0');
        $tblLook->setAttributeNS(self::NS_W, 'w:firstRow', '1');
        $tblLook->setAttributeNS(self::NS_W, 'w:noVBand', '1');
        $tblPr->appendChild($tblLook);

        $tbl->appendChild($tblPr);

        $tblGrid = $dom->createElementNS(self::NS_W, 'w:tblGrid');
        $col1 = $dom->createElementNS(self::NS_W, 'w:gridCol');
        $col1->setAttributeNS(self::NS_W, 'w:w', '5405');
        $tblGrid->appendChild($col1);
        $col2 = $dom->createElementNS(self::NS_W, 'w:gridCol');
        $col2->setAttributeNS(self::NS_W, 'w:w', '5406');
        $tblGrid->appendChild($col2);
        $tbl->appendChild($tblGrid);

        $tr = $dom->createElementNS(self::NS_W, 'w:tr');
        $tbl->appendChild($tr);

        for ($i = 0; $i < 2; $i++) {
            $tc = $dom->createElementNS(self::NS_W, 'w:tc');
            $tcPr = $dom->createElementNS(self::NS_W, 'w:tcPr');
            $tcW = $dom->createElementNS(self::NS_W, 'w:tcW');
            $tcW->setAttributeNS(self::NS_W, 'w:w', $i === 0 ? '5405' : '5406');
            $tcW->setAttributeNS(self::NS_W, 'w:type', 'dxa');
            $tcPr->appendChild($tcW);
            $tc->appendChild($tcPr);
            $tr->appendChild($tc);
        }

        return $tbl;
    }

    private function populateTableCell(DOMDocument $dom, DOMElement $cell, array $items): void
    {
        $paragraphs = [];
        foreach ($cell->childNodes as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === self::NS_W && $child->localName === 'p') {
                $paragraphs[] = $child;
            }
        }

        $template = $paragraphs[0] ?? null;

        foreach ($paragraphs as $paragraph) {
            $cell->removeChild($paragraph);
        }

        if (empty($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($template) {
                $p = $template->cloneNode(true);
                $this->setParagraphText($dom, $p, $item);
                $cell->appendChild($p);
            } else {
                $cell->appendChild($this->createBulletParagraph($dom, $item));
            }
        }
    }

    private function setParagraphText(DOMDocument $dom, DOMElement $paragraph, string $text): void
    {
        $runs = [];
        foreach ($paragraph->childNodes as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === self::NS_W && $child->localName === 'r') {
                $runs[] = $child;
            }
        }

        $templateRun = $runs[0] ?? null;
        foreach ($runs as $run) {
            $paragraph->removeChild($run);
        }

        if ($text === '') {
            return;
        }

        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $total = count($lines);
        foreach ($lines as $index => $line) {
            $run = $templateRun ? $templateRun->cloneNode(true) : $dom->createElementNS(self::NS_W, 'w:r');
            $this->clearRunChildren($run);
            $this->appendTextWithBreaks($dom, $run, $line);
            $paragraph->appendChild($run);

            if ($index < $total - 1) {
                $breakRun = $templateRun ? $templateRun->cloneNode(true) : $dom->createElementNS(self::NS_W, 'w:r');
                $this->clearRunChildren($breakRun);
                $breakRun->appendChild($dom->createElementNS(self::NS_W, 'w:br'));
                $paragraph->appendChild($breakRun);
            }
        }
    }

    private function appendTextWithBreaks(DOMDocument $dom, DOMElement $run, string $text): void
    {
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        if (empty($lines)) {
            $lines = [''];
        }

        $total = count($lines);
        foreach ($lines as $index => $line) {
            $t = $dom->createElementNS(self::NS_W, 'w:t');
            if (preg_match('/^\s|\s$/u', $line)) {
                $t->setAttributeNS(self::NS_XML, 'xml:space', 'preserve');
            }
            $t->appendChild($dom->createTextNode($line));
            $run->appendChild($t);
            if ($index < $total - 1) {
                $run->appendChild($dom->createElementNS(self::NS_W, 'w:br'));
            }
        }
    }

    private function clearRunChildren(DOMElement $run): void
    {
        $toRemove = [];
        foreach ($run->childNodes as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === self::NS_W && $child->localName === 'rPr') {
                continue;
            }
            $toRemove[] = $child;
        }

        foreach ($toRemove as $child) {
            $run->removeChild($child);
        }
    }

    private function extractText(DOMElement $node): string
    {
        $texts = [];
        foreach ($node->getElementsByTagNameNS(self::NS_W, 't') as $t) {
            $texts[] = $t->nodeValue;
        }
        return implode('', $texts);
    }

    private function formatSegment(string $label, string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        return "{$label}: {$value}";
    }

    private function splitIntoColumns(array $items, int $columns): array
    {
        $columns = max(1, $columns);
        $items = array_values(array_filter(array_map([$this, 'sanitize'], $items)));
        $perColumn = (int) ceil(count($items) / $columns);
        $chunks = [];
        for ($i = 0; $i < $columns; $i++) {
            $chunks[] = array_slice($items, $i * $perColumn, $perColumn);
        }
        return $chunks;
    }

    private function sanitize(?string $value, bool $keepLineBreaks = false): string
    {
        if ($value === null) {
            return '';
        }
        $value = str_replace("\r\n", "\n", (string) $value);
        $value = str_replace("\r", "\n", $value);

        $encoding = mb_detect_encoding($value, ['UTF-8', 'Windows-1252', 'ISO-8859-1'], true);
        if ($encoding && $encoding !== 'UTF-8') {
            $value = mb_convert_encoding($value, 'UTF-8', $encoding);
        } elseif (!$encoding) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        $value = str_replace(['â¢', 'â€¢'], '•', $value);

        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x80-\x9F]/u', '', $value);
        $value = preg_replace('/\p{Cf}/u', '', $value);
        $value = @iconv('UTF-8', 'UTF-8//IGNORE', $value) ?: $value;
        if (!$keepLineBreaks) {
            $value = preg_replace('/\s+/u', ' ', $value);
        } else {
            $value = preg_replace('/[ \t]+/u', ' ', $value);
            $value = preg_replace("/\n{3,}/u", "\n\n", $value);
        }

        return trim($value);
    }

    private function sanitizeArray(array $values): array
    {
        $clean = [];
        foreach ($values as $value) {
            $sanitized = $this->sanitize($value, keepLineBreaks: true);
            if ($sanitized !== '') {
                $clean[] = $sanitized;
            }
        }
        return $clean;
    }

    private function buildFileBaseName(string $name): string
    {
        $name = preg_replace('/[\\\\\\/:*?"<>|]+/', ' ', $name);
        $name = trim(preg_replace('/\s+/', ' ', $name), " .");
        return $name !== '' ? $name : 'CV';
    }

    private function buildUniquePath(string $directory, string $baseName): string
    {
        $index = 0;
        do {
            $suffix = $index > 0 ? ' (' . $index . ')' : '';
            $fileName = $baseName . $suffix . '.docx';
            $fullPath = $directory . DIRECTORY_SEPARATOR . $fileName;
            $index++;
        } while (file_exists($fullPath));

        return $fullPath;
    }

    private function buildFromProvidedName(string $directory, string $fileName): string
    {
        $fileName = trim($fileName);
        if ($fileName === '') {
            throw new \InvalidArgumentException('Provided file name must not be empty.');
        }

        $fileName = preg_replace('/[\\\\\\/:*?"<>|]+/', ' ', $fileName);
        if (!str_ends_with(strtolower($fileName), '.docx')) {
            $fileName .= '.docx';
        }

        $fileName = trim(preg_replace('/\s+/', ' ', $fileName));
        if ($fileName === '') {
            $fileName = 'CV.docx';
        }

        return $directory . DIRECTORY_SEPARATOR . $fileName;
    }
}


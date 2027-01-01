<?php
declare(strict_types=1);

namespace Fricke;

use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Report\PdfRenderer;
use Fisharebest\Webtrees\Report\ReportPdfFootnote;
use Fisharebest\Webtrees\Report\ReportPdfImage;
use Fisharebest\Webtrees\Report\ReportPdfLine;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Module\ModuleReportInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Report\ReportParserGenerate;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Validator;

final class PrintRequest implements RequestHandlerInterface
{
    public function __construct(private RequestHandlerInterface $original) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $route = Validator::attributes($request);
        $query = Validator::queryParams($request);
        $id = $route->string('report');
        $module = Registry::container()->get(ModuleService::class)->findByName($id);
        if (!$module instanceof ModuleReportInterface || !in_array($id, [
            'individual_report','individual_ext_report','family_group_report','relative_ext_report',
            'pedigree_report','ahnentafel_report','descendancy_report','fact_sources',
            'birth_report','death_report','marriage_report','occupation_report','cemetery_report',
            'bdm_report','missing_facts_report','change_report',
        ], true)
            || $request->getAttribute('theme')?->name() !== '_fricke_register_'
            || $query->string('format') !== 'PDF' || I18N::direction() === 'rtl') {
            return $this->original->handle($request);
        }

        $tree = $route->tree();
        $user = $route->user();
        Auth::checkComponentAccess($module, ModuleReportInterface::class, $tree, $user);
        $vars = $query->array('vars');
        foreach ($query->array('varnames') as $key) {
            $vars[$key] ??= '';
        }
        $dest = $query->string('destination');
        $user->setPreference('default-report-format', 'PDF');
        $user->setPreference('default-report-destination', $dest);
        $book = new Book($id, $tree->name() === 'Fricke' ? 'Fricke Stammbaum' : $tree->title(), !array_key_exists('colors', $vars) || !empty($vars['colors']));
        ob_start();
        try {
            new UnabridgedParser($module->resourcesFolder() . $module->xmlFilename(), $book, $vars, $tree);
            $pdf = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $headers = ['content-type' => 'application/pdf', 'cache-control' => 'private, no-store'];
        if ($dest === 'download') {
            $headers['content-disposition'] = 'attachment; filename="' . addcslashes($id, '"') . '.pdf"';
        }
        return response($pdf, 200, $headers);
    }
}

// XML width limits apply to the old fixed boxes. The book wraps names and facts.
final class UnabridgedParser extends ReportParserGenerate
{
    protected function getPersonNameStartHandler(array $attrs): void
    {
        unset($attrs['truncate']);
        parent::getPersonNameStartHandler($attrs);
    }

    protected function gedcomValueStartHandler(array $attrs): void
    {
        unset($attrs['truncate']);
        parent::gedcomValueStartHandler($attrs);
    }
}

final class Book extends PdfRenderer
{
    private array $sources = [];
    private array $photos = [];
    private array $rust;
    private const INK = [34, 36, 44];
    private const GREY = [81, 85, 94];
    private const HAIR = [210, 206, 199];
    private float $w;
    private float $end;
    private float $y;
    private string $subject = '';
    private array $titles = [];
    private int $folio = 0;

    public function __construct(private string $id, private string $brand, bool $color)
    {
        $this->rust = $color ? [171, 63, 16] : self::INK;
    }

    // Read the parsed XML elements, including the original authorization-filtered
    // image bytes. Never query the GEDCOM records again during composition.
    private function unpack(object $element): array
    {
        return (function () { return get_object_vars($this); })->call($element);
    }

    private function tokens(object $el): array
    {
        $a = $this->unpack($el);
        if ($el instanceof ReportPdfImage) {
            $this->photos[] = $a;
            return [['image', '', count($this->photos)-1]];
        }
        if (isset($a['elements'])) {
            $parts = [];
            foreach ($a['elements'] as $child) {
                if (is_object($child)) {
                    array_push($parts, ...$this->tokens($child));
                }
            }
            return $parts;
        }
        $value = trim(html_entity_decode($el->getValue(), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($el instanceof ReportPdfFootnote && $value !== '') {
            $this->sources[$value] ??= count($this->sources)+1;
            return [['citation', '[' . $this->sources[$value] . ']']];
        }
        return [[$a['styleName'] ?? '', $value]];
    }

    private function rows(array $elements): array
    {
        $rows = $row = [];
        foreach ($elements as $el) {
            if ($el instanceof ReportPdfLine || is_string($el)) {
                if ($row) { $rows[] = $row; $row = []; }
                if ($el === 'addpage') { $rows[] = [['break', '', []]]; }
                continue;
            }
            $a = $this->unpack($el);
            $tokens = $this->tokens($el);
            if ($el instanceof ReportPdfImage) {
                if ($row) { $rows[] = $row; $row = []; }
                $rows[] = [['image', '', $tokens, -1]];
                continue;
            }
            $row[] = [$tokens[0][0] ?? '', $this->join($tokens), $tokens, $a['left'] ?? -1];
            if ($a['newline'] ?? true) { $rows[] = $row; $row = []; }
        }
        if ($row) { $rows[] = $row; }
        return $rows;
    }

    private function join(array $tokens): string
    {
        return preg_replace('/\s+([,.;:)])|(?<=\() +/u', '$1', trim(implode(' ', array_column($tokens, 1))));
    }

    private function bar(float $x, float $y, float $w, float $h, array $ink = self::HAIR): void
    {
        $this->tcpdf->Rect($x, $y, $w, $h, 'F', [], $ink);
    }

    private function font(float $size, string $face): void
    {
        $this->tcpdf->setFont(str_contains($face, 'S') ? 'dejavuserif' : 'dejavusans', str_replace('S', '', $face), $size);
    }

    private function put(float $x, float $y, float $w, string $text, float $size = 10, string $face = '', array $ink = self::INK, string $align = 'L'): void
    {
        $this->font($size, $face);
        $this->tcpdf->setTextColor(...$ink);
        $this->tcpdf->SetXY($x, $y);
        $this->tcpdf->Cell($w, $size*1.25, $text, 0, 0, $align, false, '', 1);
    }

    private function lines(string $text, float $w, float $size, string $face = ''): array
    {
        $this->font($size, $face);
        $lines = [];
        foreach (preg_split('/\R/u', trim($text)) as $p) {
            $line = '';
            foreach (preg_split('/\s+/u', trim($p)) as $word) {
                $next = ltrim($line . ' ' . $word);
                if ($this->tcpdf->GetStringWidth($next) <= $w) { $line = $next; continue; }
                if ($line !== '') { $lines[] = $line; }
                $line = $word;
                while (mb_strlen($line) > 1 && $this->tcpdf->GetStringWidth($line) > $w) {
                    $n = max(1, (int) (mb_strlen($line) * $w / $this->tcpdf->GetStringWidth($line)));
                    $lines[] = mb_substr($line, 0, $n);
                    $line = mb_substr($line, $n);
                }
            }
            $lines[] = $line;
        }
        return $lines;
    }

    private function page(): void
    {
        $p = $this->tcpdf;
        $p->AddPage();
        ++$this->folio;
        $this->titles[$this->folio] = $this->subject ?: $this->title;
        $this->w = $p->getPageWidth()-84;
        $this->end = $p->getPageHeight()-54;
        $w = $this->w;
        $p->Polygon([44,25,51,25,52,29,50,31,53,40,47.5,45,42,40,45,31,43,29], 'F', [], $this->rust);
        $this->put(60, 27, $w*.47, $this->brand, 12, 'B');
        $this->put(42+$w*.53, 29, $w*.47, mb_strtoupper($this->title), 9, 'B', $this->rust, 'R');
        $this->bar(42, 56, $w, .75, self::INK);
        $this->y = 74;
    }

    private function folios(): void
    {
        $w = $this->w;
        for ($i=1; $i <= $this->folio; $i++) {
            $this->tcpdf->setPage($i);
            $this->bar(42, $this->end+10, $w, .6);
            $this->put(42, $this->end+19, $w-150, $this->titles[$i] ?? $this->title, 8, 'B', self::GREY);
            $this->put(42+$w-149, $this->end+19, 110, date('Y-m-d'), 8, '', self::GREY, 'R');
            $this->put(42+$w-31, $this->end+17, 31, sprintf('%02d', $i), 10, 'B', $this->rust, 'R');
        }
    }

    private function room(float $h): void
    {
        if ($this->y > 74 && $this->y+$h > $this->end) { $this->page(); }
    }

    private function prose(string $text, float $size = 11, string $face = 'S', float $indent = 0, array $ink = self::INK): void
    {
        $w = $this->w-$indent;
        foreach ($this->lines($text, $w, $size, $face) as $line) {
            $this->room($size*1.5);
            $this->put(42+$indent, $this->y, $w, $line, $size, $face, $ink);
            $this->y += $size*1.5;
        }
    }

    private function section(string $label, float $keep = 122): void
    {
        $this->room($keep);
        $this->y += 9;
        $this->bar(42, $this->y, 24, 2, $this->rust);
        $this->y += 6;
        $this->prose(mb_strtoupper($label), 10, 'B', 0, $this->rust);
        $this->y += 6;
    }

    // Measure both sides before placing either. An unusually long entry gets
    // the full page width and can continue across as many pages as it needs.
    private function spread(array $items, int $columns = 2): void
    {
        $gap = 26;
        $w = ($this->w+$gap)/$columns-$gap;
        foreach (array_chunk($items, $columns) as $pair) {
            $sides = [];
            $height = 0;
            foreach ($pair as $parts) {
                $lines = [];
                $h = 7;
                foreach ($parts as [$text,$size,$face,$ink]) {
                    if ($text === '') { continue; }
                    foreach ($this->lines($text, $w, $size, $face) as $line) {
                        $lines[] = [$line,$size,$face,$ink];
                        $h += $size*1.35;
                    }
                    $h += 2;
                    $lines[] = ['',0,'',[]];
                }
                $height = max($height, $h+3);
                $sides[] = $lines;
            }
            if ($height > $this->end-74) {
                foreach ($pair as $parts) {
                    $this->room(65);
                    foreach ($parts as [$text,$size,$face,$ink]) {
                        if ($text !== '') { $this->prose($text, $size, $face, 0, $ink); }
                    }
                    $this->y += 10;
                }
                continue;
            }
            $this->room($height);
            foreach ($sides as $i => $lines) {
                $x = 42+$i*($w+$gap);
                $this->bar($x, $this->y, $w, .6);
                $top = $this->y+7;
                foreach ($lines as [$line,$size,$face,$ink]) {
                    if (!$size) { $top += 2; continue; }
                    $this->put($x, $top, $w, $line, $size, $face, $ink);
                    $top += $size*1.35;
                }
            }
            $this->y += $height;
        }
    }

    private function entry(string $role, string $name, string $details = ''): array
    {
        return [
            [mb_strtoupper($role), 8, 'B', $this->rust],
            [$name, 13, 'SB', self::INK],
            [$details, 9.5, '', self::GREY],
        ];
    }

    private function heading(string $text, ?int $portrait = null): void
    {
        $this->subject = $text;
        if ($this->y > 74) { $this->page(); }
        $this->titles[$this->folio] = $text;
        $width = $this->w;
        $top = $this->y;
        $height = 0;
        if ($portrait !== null) {
            $image = $this->photos[$portrait];
            $ratio = 85/max(1,$image['width'],$image['height']);
            $width -= $image['width']*$ratio+18;
            $height = $image['height']*$ratio;
            $this->tcpdf->Image($image['src'],42+$width+18,$top,$image['width']*$ratio,$height);
        }
        $size = 29;
        while ($size > 21 && count($this->lines($text,$width,$size,'SB')) > 1) { --$size; }
        $lines = $this->lines($text,$width,$size,'SB');
        $this->y += max(0, ($height-count($lines)*$size*1.3)/2);
        foreach ($lines as $line) {
            $this->room($size*1.3);
            $this->put(42,$this->y,$width,$line,$size,'SB');
            $this->y += $size*1.3;
        }
        $this->y = max($this->y,$top+$height);
        $this->y += 8;
    }

    private function picture(int $index): void
    {
        $a = $this->photos[$index];
        $scale = min(150/max(1,$a['width']), 145/max(1,$a['height']));
        $this->room($a['height']*$scale+12);
        $this->tcpdf->Image($a['src'],42,$this->y,$a['width']*$scale,$a['height']*$scale);
        $this->y += $a['height']*$scale+12;
    }

    private function profile(array $rows): void
    {
        $family = $this->id === 'family_group_report';
        $parents = false;
        $joint = [];
        $skip = null;
        $unknown = I18N::translate('Sex').' '.I18N::translateContext('unknown sex','Unknown');
        $cards = [];
        $flush = function () use (&$cards,&$joint) {
            $this->spread($cards);
            foreach ($joint as $event) {
                $this->room(32);
                $this->bar(42,$this->y,$this->w,.6);
                $this->y += 6;
                $this->prose($event,11,'SB',0,$this->rust);
                $this->y += 6;
            }
            $joint = [];
            $cards = [];
        };
        foreach ($rows as $offset=>$row) {
            if ($offset === $skip) { continue; }
            [$kind,$label,$tokens] = $row[0];
            $all = array_merge(...array_column($row, 2));
            $text = $this->join($all);
            foreach ($all as $part) {
                if ($part[0] === 'image') { $flush(); $this->picture($part[2]); }
            }
            if ($kind === 'image' && $text !== '') {
                $all = array_values(array_filter($all,static fn ($part) => $part[0] !== 'image'));
                $kind = $all[0][0] ?? '';
                $tokens = $all;
            }
            if ($kind === 'break') { $flush(); continue; }
            if ($text === '') { continue; }
            if ($kind === 'pageheader') {
                $flush();
                if ($text === I18N::translate('Sources') && $this->sources) { continue; }
                if ($family) {
                    $text = preg_replace('/^'.preg_quote(I18N::translate('Family'),'/').'\s+/u','',$text);
                    $text = str_replace(' + ', ' & ', $text);
                }
                $portrait = null;
                if (($rows[$offset+1][0][0] ?? '') === 'image') {
                    $portrait = $rows[$offset+1][0][2][0][2];
                    $skip = $offset+1;
                }
                $this->heading($text,$portrait);
            } elseif ($kind === 'title' || ($family && $kind === 'text' && count($all) === 1)) {
                $flush();
                $parents = $text === I18N::translate('Family with parents');
                $this->section($text);
            } elseif ($kind === 'text' && ($tokens[1][0] ?? '') === 'name') {
                $partners = $row[0][3] == 0;
                $role = $tokens[0][1];
                if ($role === $unknown && $row[0][3] > 0) {
                    $role = $parents ? I18N::translate('Sibling') : I18N::translate('Child');
                }
                $detail = $this->join(array_slice($all,2));
                if (str_starts_with($detail,'(') && str_ends_with($detail,')')) {
                    $detail = substr($detail,1,-1);
                }
                $cards[] = $this->entry($role, $tokens[1][1], $detail);
            } elseif ($family && $cards && $kind === 'fact' && $tokens[0][1] === I18N::translate('Marriage') && $row[0][3] == 15 && !empty($partners)) {
                $joint[] = $text;
            } elseif ($family && $cards) {
                $cards[array_key_last($cards)][] = [$text, 9.5, '', self::GREY];
            } elseif ($kind === 'fact') {
                $flush();
                $this->room(32);
                $this->bar(46,$this->y+5,5,5,$this->rust);
                $this->put(60,$this->y,104,$tokens[0][1],10,'B');
                $details = array_slice($all,1);
                $refs = array_filter($details,static fn ($part) => $part[0] === 'citation');
                $values = array_filter($details,static fn ($part) => $part[0] !== 'citation');
                $this->prose($this->join(array_merge($values,$refs)),11,'S',130);
                $this->y += 6;
            } else {
                $flush();
                $this->prose($text);
                $this->y += 5;
            }
        }
        $flush();
    }

    private function pedigree(array $rows): void
    {
        $people = $extra = [];
        $n = 0;
        $labels = [I18N::translate('Birth'), I18N::translate('Marriage'), I18N::translate('Death')];
        foreach ($rows as $row) {
            foreach ($row as [$style,$text,$tokens,$left]) {
                if ($style === 'label1' && preg_match('/^(\\d+)\\./', $text, $match)) {
                    $n = (int) $match[1];
                } elseif ($text !== '' && in_array($left,[38.0,48.0],true) && $n === 31) {
                    $extra[] = [$style === 'name' ? I18N::translate('Spouse') : I18N::translate('Child'), $text];
                } elseif ($text !== '' && $n) {
                    if ($style === 'name') {
                        $people[$n]['name'] = $text;
                        continue;
                    }
                    foreach (preg_split('/\R/u',$text) as $line) {
                        $line = trim($line);
                        if ($line === '' || in_array($line,$labels,true)) { continue; }
                        foreach ($labels as $label) {
                            if (str_starts_with($line,$label.' ')) {
                                $people[$n]['facts'][$label][] = trim(substr($line,strlen($label)));
                                continue 2;
                            }
                        }
                        $people[$n]['facts'][''][] = $line;
                    }
                }
            }
        }
        if (empty($people[1]['name'])) { $this->register($rows); return; }
        $this->heading($people[1]['name']);
        foreach ($people as $i=>$person) {
            $facts = [];
            foreach ($person['facts'] ?? [] as $label=>$values) {
                $facts[] = trim($label.'   '.implode(', ',$values));
            }
            $people[$i]['detail'] = implode("\n",$facts);
        }
        if ($people[1]['detail'] !== '') {
            $this->prose($people[1]['detail'],10,'',0,self::GREY);
        }
        $this->y += 14;
        // Ahnentafel IDs give each child two parent slots, 2n and 2n+1.
        // Never join relatives across a missing link.
        $this->branch(1,$people);
        if ($extra) {
            $this->section(I18N::translate('Family'),74);
            foreach ($extra as [$role,$name]) { $this->prose($role.'   '.$name); }
        }
    }

    private function branch(int $root, array $people): void
    {
        $depth = 0;
        foreach (array_keys($people) as $i) {
            $d = 0;
            while ($i > $root) { $i = intdiv($i,2); ++$d; }
            if ($i === $root) { $depth = max($depth,$d); }
        }
        if (!$depth) { return; }
        $count = min($depth, $this->w > 650 ? 4 : 3);
        do {
            $step = $this->w/$count;
            $width = $step-30;
            $more = [];
            $measure = function (int $id,int $level) use (&$measure,&$more,$people,$count,$width) {
                if (!isset($people[$id])) { return null; }
                if ($level > $count) { $more[intdiv($id,2)] = true; return null; }
                $children = array_filter([$measure(2*$id,$level+1),$measure(2*$id+1,$level+1)]);
                $size = $level === 1 ? 14 : 11;
                $name = $this->lines($people[$id]['name'] ?? '…',$width,$size,'SB');
                $detail = $people[$id]['detail'] === '' ? [] : $this->lines($people[$id]['detail'],$width,9);
                $own = 16 + count($name)*($size+3) + count($detail)*12;
                $height = max($own+25,array_sum(array_column($children,'height')));
                return compact('id','name','size','detail','height','own','children');
            };
            $nodes = array_filter([$measure($root*2,1),$measure($root*2+1,1)]);
            $height = array_sum(array_column($nodes,'height'));
            if ($height <= $this->end-$this->y || $count === 1) { break; }
            --$count;
        } while (true);
        if (!$nodes) { return; }
        $this->room($height);
        $draw = function (array $nodes,int $level,float $top,float $anchor) use (&$draw,$step,$width,$more) {
            $x = 42+$step*($level-1)+18;
            foreach ($nodes as $node) {
                $mid = $top+$node['height']/2;
                $this->bar($x-15,min($anchor,$mid),1,abs($anchor-$mid)+1,$this->rust);
                $this->bar($x-15,$mid,11,1,$this->rust);
                $y = $mid-$node['own']/2;
                $this->bar($x-4,$y-5,$width+7,$node['own']+10,$this->rust === self::INK ? [245,245,245] : [246,244,240]);
                $role = $node['id']%2 ? I18N::translate('Mother') : I18N::translate('Father');
                $this->put($x,$y,$width,mb_strtoupper($role).'   /   '.$node['id'],8,'B',$this->rust);
                $y += 13;
                foreach ($node['name'] as $line) {
                    $this->put($x,$y,$width,$line,$node['size'],'SB');
                    $y += $node['size']+3;
                }
                foreach ($node['detail'] as $line) {
                    $this->put($x,$y,$width,$line,9,'',self::GREY);
                    $y += 12;
                }
                if ($node['children']) {
                    $this->bar($x+$width+2,$mid,14,1,$this->rust);
                    $draw($node['children'],$level+1,$top,$mid);
                } elseif (isset($more[$node['id']])) {
                    $this->put($x,$y,$width,'→  '.$node['id'],9,'B',$this->rust);
                }
                $top += $node['height'];
            }
        };
        $this->bar(42,$this->y,$this->w,.6);
        $draw($nodes,1,$this->y,$this->y);
        $this->y += $height;
        foreach ($more as $id=>$unused) {
            $this->page();
            $this->prose($id.'   '.($people[$id]['name'] ?? '…'),18,'SB');
            $this->y += 10;
            $this->branch($id,$people);
        }
    }

    private function register(array $rows): void
    {
        $labels = [];
        $headline = $this->title;
        foreach ($this->rows($this->headerElements) as $r) {
            if (count($r)>1) { $labels = array_column($r,1); }
            elseif ($r[0][0] === 'header2' && $r[0][1] !== '') { $headline .= ' — '.$r[0][1]; }
            elseif ($r[0][0] === 'header' && $r[0][1] !== '') { $headline = $r[0][1]; }
        }
        $this->heading($headline);
        $batch = [];
        $flush = function () use (&$batch) {
            $this->spread($batch);
            $batch = [];
        };
        foreach ($rows as $row) {
            [$style,$first] = $row[0];
            $text = $this->join($row);
            foreach ($row as $col) {
                foreach ($col[2] as $part) {
                    if ($part[0] === 'image') { $flush(); $this->picture($part[2]); }
                }
            }
            if ($text === '') { continue; }
            if (in_array($style,['subheader','header2','listtype','title'],true)) {
                $flush();
                $this->section($text);
            } elseif (count($row)>1 && in_array($style,['label','list_label'],true)) {
                $flush();
                $labels = array_column($row,1);
            } elseif (in_array($this->id,['ahnentafel_report','descendancy_report'],true)) {
                $this->room(36);
                if (count($row)>1) {
                    $this->put(42,$this->y,38,$first,11,'B',$this->rust);
                    $this->prose($this->join(array_slice($row,1)),11,'S',42);
                } else {
                    $this->prose($text,10,'B',42,self::GREY);
                }
                $this->y += 6;
            } elseif ($this->id === 'bdm_report' && count($row) > 1) {
                $card = [[$row[0][2][0][1],13,'SB',self::INK]];
                foreach ($row as $i=>$col) {
                    $raw = $i ? $col[1] : $this->join(array_slice($col[2],1));
                    $fields = [];
                    foreach (preg_split('/\R/u',$raw) as $field) {
                        $field = trim($field);
                        if ($field !== '' && !str_ends_with($field,':')) { $fields[] = preg_replace('/^([^:]+):(?=\pL)/u', '$1: ', $field); }
                    }
                    if (!$fields) { continue; }
                    if ($i && !empty($labels[$i])) { $card[] = [$labels[$i],9,'B',$this->rust]; }
                    $card[] = [implode('   ·   ', $fields),9.5,'',self::GREY];
                }
                $batch[] = $card;
            } elseif ($style === 'minibold' && $batch) {
                $batch[array_key_last($batch)][] = [$text,9,'',self::GREY];
            } elseif (count($row) === 1) {
                $flush();
                if ($this->id === 'missing_facts_report' && $style === 'list_label') {
                    // The stock parser returns a counter's identifier when its value is zero.
                    $text = preg_replace('/\b(nrprinted|nrmissingevent|nrevent|nrrelatives)\b/', I18N::number(0), $text);
                }
                $this->prose($text,11,'B');
                $this->y += 8;
            } else {
                $card = [[$first,13,'SB',self::INK]];
                foreach ($row as $i=>$col) {
                    if (!$i || $col[1] === '') { continue; }
                    $prefix = !empty($labels[$i]) ? $labels[$i] . '   ' : '';
                    $card[] = [$prefix.$col[1],10,'',self::GREY];
                }
                if ($first === '' && $batch && in_array($this->id,['missing_facts_report','fact_sources'],true)) {
                    array_push($batch[array_key_last($batch)], ...array_slice($card,1));
                } else {
                    $batch[] = $card;
                }
            }
        }
        $flush();
    }

    public function body(): void
    {
        $p = $this->tcpdf;
        $p->setPrintHeader(false);
        $p->setPrintFooter(false);
        $p->setAutoPageBreak(false,0);
        $p->setMargins(0,0,0);
        $p->setCellPaddings(0,0,0,0);
        $rows = $this->rows($this->bodyElements);
        $this->subject = ($rows[0][0][0] ?? '') === 'pageheader' ? $rows[0][0][1] : '';
        $this->page();
        match ($this->id) {
            'individual_report','individual_ext_report','family_group_report' => $this->profile($rows),
            'pedigree_report' => $this->pedigree($rows),
            default => $this->register($rows),
        };
        if ($this->sources) {
            $this->section(I18N::translate('Sources'),70);
            foreach ($this->sources as $text=>$index) {
                $this->prose('[' . $index . ']   ' . $text,9,'',0,self::GREY);
                $this->y += 6;
            }
        }
        $this->folios();
    }
}

<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Fricke;

use Fisharebest\Webtrees\Registry;
use Psr\Http\Message\ServerRequestInterface;
use TCPDF;

final class PrintEdition extends TCPDF
{
    /**
     * Keep the webtrees layout API when using TCPDF 7.
     */
    public function getRemainingWidth(): float
    {
        $margins = $this->getMargins();
        $end = $this->getRTL() ? $margins['left'] : $margins['right'];
        return $this->getPageWidth() - $end - $this->GetX();
    }

    /**
     * Keep the webtrees layout API when using TCPDF 7.
     */
    public function checkPageBreak($h = 0, $y = null, $addpage = true): bool
    {
        if (($y ?? parent::GetY()) + $h <= $this->getPageHeight() - $this->getBreakMargin() || !$this->AcceptPageBreak()) {
            return false;
        }
        if ($addpage) {
            $x = $this->GetX();
            $this->AddPage();
            $this->SetX($x);
        }
        return true;
    }

    private const INK = [34, 36, 46];
    private const RULE = [211, 207, 199];
    private string $treeTitle = '';
    private bool $edition = false;
    private bool $pedigree = false;
    private bool $narrative = false;
    private bool $profile = false;
    private bool $flow = false;
    private array $accent = [212, 78, 16];

    // Most webtrees text boxes skip checkPageBreak(). Wait until the next
    // row requests its origin so the last row never adds a blank page.
    public function GetY()
    {
        if ($this->flow && $this->lmargin === $this->orig_lmargin
            && $this->GetX() <= $this->orig_lmargin + 15.1
            && parent::GetY() + 24 > $this->getPageHeight() - $this->getBreakMargin()) {
            $x = $this->GetX();
            $this->AddPage();
            $this->SetX($x);
        }
        return parent::GetY();
    }

    public function Close()
    {
        $this->flow = false;
        parent::Close();
    }

    public function Header()
    {
        if (!$this->edition) {
            return parent::Header();
        }
        $x = max(27, $this->orig_lmargin);
        $w = $this->getPageWidth() - $x - max(27, $this->orig_rmargin);
        $this->Polygon([$x+3,19,$x+9,19,$x+10,23,$x+8,25,$x+12,35,$x+6,40,$x,35,$x+4,25,$x+2,23], 'F', [], $this->accent);
        $this->setTextColor(...self::INK);
        $this->setFont('dejavusans', 'B', 13);
        $this->SetXY($x+17, 19);
        $this->Cell($w/2, 20, $this->treeTitle, 0, 0, 'L', false, '', 1);
        $this->setFont('dejavusans', 'B', 9);
        $this->SetXY($x+$w/2, 19);
        $this->Cell($w/2, 20, mb_strtoupper($this->getHeaderData()['title']), 0, 0, 'R', false, '', 1);
        parent::Rect($x, 49, $w, 0.6, 'F', [], self::RULE);
        parent::Rect($x, 48, 42, 2, 'F', [], $this->accent);
    }

    public function setHeaderData($_ln = '', $_lw = 0, $_ht = '', $_hs = '', $_tc = [0, 0, 0], $_lc = [0, 0, 0])
    {
        parent::setHeaderData($_ln, $_lw, $_ht, $_hs, $_tc, $_lc);
        $request = Registry::container()->get(ServerRequestInterface::class);
        $this->edition = !$this->getRTL() && $request->getAttribute('theme')?->name() === '_fricke_register_';
        if (!$this->edition) {
            return;
        }
        $tree = $request->getAttribute('tree');
        $this->treeTitle = $tree?->name() === 'Fricke' ? 'Fricke Stammbaum' : ($tree?->title() ?? 'webtrees');
        $report = $request->getAttribute('report') ?? basename((string) ($_GET['route'] ?? ''));
        $this->profile = $report === 'individual_report';
        $this->pedigree = $report === 'pedigree_report';
        $this->narrative = in_array($report, ['ahnentafel_report', 'descendancy_report'], true);
        $this->flow = in_array($report, ['family_group_report', 'individual_report'], true);
        if (in_array('colors', (array) ($_GET['varnames'] ?? []), true) && empty($_GET['vars']['colors'])) {
            $this->accent = self::INK;
        }
        if ($this->flow) {
            $pad = $this->profile ? 3.5 : 1.15;
            $this->setCellPaddings(5, $pad, 5, $pad);
            $this->setCellHeightRatio(1.45);
        }
    }

    public function Footer()
    {
        if (!$this->edition) {
            return parent::Footer();
        }
        $x = max(27, $this->orig_lmargin);
        $y = $this->getPageHeight() - 29;
        $w = $this->getPageWidth() - $x - max(27, $this->orig_rmargin);
        parent::Rect($x, $y, $w, 0.6, 'F', [], self::RULE);
        $this->setFont('dejavusans', '', 8);
        $this->setTextColor(83, 85, 94);
        $this->SetXY($x, $y+3);
        $this->Cell($w/2, 14, date('Y-m-d')  . '    /    webtrees');
        $this->SetXY($x+$w/2, $y+3);
        $this->Cell($w/2, 14, $this->getAliasNumPage() . '  /  ' . $this->getAliasNbPages(), 0, 0, 'R');
    }

    public function Line($_x1, $_y1, $_x2, $_y2, $_style = [])
    {
        if ($this->pedigree && !$_style) {
            $_style = ['width' => .7, 'color' => $_x1 == $_x2 ? $this->accent : [99, 102, 112]];
        }
        return parent::Line($_x1, $_y1, $_x2, $_y2, $_style);
    }

    public function Rect($_x, $_y, $_w, $_h, $_style = '', $_border_style = [], $_fill_color = [])
    {
        if ($this->flow && in_array($_style, ['D', 'DF'], true)) {
            if (!$this->profile && $_w > $this->getPageWidth() * .78 && $_x < $this->orig_lmargin + 5) {
                parent::Rect($_x, $_y, $_w, $_h, 'F', [], [244, 242, 238]);
                return parent::Rect($_x, $_y, 2, $_h, 'F', [], $this->accent);
            }
            return parent::Rect($_x, $_y+$_h-.4, $_w, .4, 'F', [], self::RULE);
        }
        return parent::Rect($_x, $_y, $_w, $_h, $_style, $_border_style, $_fill_color);
    }

    public function MultiCell(...$args)
    {
        if ($this->flow && ($args[11] ?? false) && !empty($args[3])) {
            $args[3] = 0;
            $heading = str_contains(strtoupper($this->getFontStyle()), 'B');
            $args[5] = false;
            $this->setTextColor(...($heading && $this->accent !== self::INK ? [149, 56, 12] : self::INK));
        }
        return parent::MultiCell(...$args);
    }

    public function setFont($_family, $_style = '', $_size = null, $_fontfile = '', $_subset = 'default', $_out = true)
    {
        if ($this->narrative && $_size == 12 && strtolower($_style) === 'b') {
            $_family = 'dejavuserif';
        }
        if ($this->flow && $_size == 14) {
            $_family = 'dejavuserif';
            $_style = 'B';
            $_size = $this->profile ? 19 : 15;
        } elseif ($this->flow && $_size == 8) {
            $_size = 9;
        }
        return parent::setFont($_family, $_style, $_size, $_fontfile, $_subset, $_out);
    }
}

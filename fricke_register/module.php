<?php
declare(strict_types=1);

use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\WebtreesTheme;
use Fisharebest\Webtrees\View;
use Fisharebest\Webtrees\I18N;

return new class extends WebtreesTheme implements ModuleCustomInterface {
    use ModuleCustomTrait;

    public function title(): string { return 'Fricke Stammbaum'; }
    public function customModuleAuthorName(): string { return 'elkin.de'; }
    public function customModuleVersion(): string { return '1.8.0'; }
    public function resourcesFolder(): string { return __DIR__ . '/resources/'; }
    public function bootstrapColorScheme(): string { return 'dark'; }

    public function boot(): void
    {
        // Only customize the TCPDF 7 report adapter. Leave other export engines alone.
        if (($_GET['format'] ?? '') === 'PDF'
            && !class_exists(\Fisharebest\Webtrees\Report\TcpdfWrapper::class, false)
            && class_exists(\TCPDF::class) && !method_exists(\TCPDF::class, 'getRemainingWidth')
            && class_exists(\TCPDF_ENGINE::class, false)) {
            require_once __DIR__ . '/print.php';
            class_alias(\Fricke\PrintEdition::class, \Fisharebest\Webtrees\Report\TcpdfWrapper::class);
        }
        View::registerNamespace($this->name(), __DIR__ . '/views/');
        View::registerCustomView('::individual-page', $this->name() . '::profile');
        foreach (['personal_facts','relatives','sources_tab','media','notes'] as $tab) {
            View::registerCustomView('::modules/' . $tab . '/tab', $this->name() . '::' . $tab);
        }
        View::registerCustomView('::modules/relatives/family', $this->name() . '::family');
        View::registerCustomView('::modules/media-list/page', $this->name() . '::library');
        View::registerCustomView('::modules/lightbox/tab', $this->name() . '::album');
        View::registerCustomView('::media-page', $this->name() . '::media-page');
        View::registerCustomView('::pending-changes-page', $this->name() . '::review');
        View::registerCustomView('::lists/surnames-table', $this->name() . '::directory');
        View::registerCustomView('::modules/lifespans-chart/chart', $this->name() . '::lifespans');
        View::registerCustomView('::modules/timeline-chart/page', $this->name() . '::time-page');
        View::registerCustomView('::modules/timeline-chart/chart', $this->name() . '::chronology');
        View::registerCustomView('::modules/pedigree-map/chart', $this->name() . '::pedigree-map');
        View::registerCustomView('::modules/pedigree-map/page', $this->name() . '::places');
        View::registerCustomView('::modules/place-hierarchy/map', $this->name() . '::hierarchy');
        View::registerCustomView('::modules/places/tab', $this->name() . '::map-tab');
        View::registerCustomView('::family-page', $this->name() . '::household');
        View::registerCustomView('::tree-page', $this->name() . '::home');
        View::registerCustomView('::modules/interactive-tree/page', $this->name() . '::explore');
        View::registerCustomView('::modules/interactive-tree/tab', $this->name() . '::interactive-tab');
    }

    public function stylesheets(): array
    {
        $request = \Fisharebest\Webtrees\Registry::container()->get(\Psr\Http\Message\ServerRequestInterface::class);
        $tree = $request->getAttribute('tree');
        $root = $tree instanceof \Fisharebest\Webtrees\Tree ? $tree->significantIndividual(\Fisharebest\Webtrees\Auth::user()) : null;
        $picker = $root && !$root->canShow() ? $root->xref() : '';
        View::push('styles');
        echo '<link rel="icon" type="image/svg+xml" sizes="any" href="' . e($this->assetUrl('tie.svg')) . '" data-fricke>';
        echo '<link rel="apple-touch-icon" sizes="180x180" href="' . e($this->assetUrl('tie.png')) . '" data-fricke>';
        View::endpush();
        View::push('javascript');
        echo '<script defer src="' . e($this->assetUrl('navigation.js')) . '" data-picker="' . e($picker) . '" data-close="' . e(str_starts_with(I18N::languageTag(), 'de') ? 'Schließen' : I18N::translate('Close')) . '" data-enlarge="' . e(I18N::translate('Zoom in')) . '" data-reduce="' . e(I18N::translate('Zoom out')) . '" data-menu="' .
            e(\Fisharebest\Webtrees\I18N::translate('Menu')) . '"></script>';
        echo '<script defer src="' . e($this->assetUrl('kin.js')) . '"></script>';
        echo '<script defer src="' . e($this->assetUrl('viewer.js')) . '" data-note="' . e(I18N::translate('Note')) . '" data-media="' . e(I18N::translate('Media object')) . '" data-label="' . e(I18N::translate('Media')) . '"></script>';
        View::endpush();
        return [...parent::stylesheets(), $this->assetUrl('fonts.css'), $this->assetUrl('register.css'), $this->assetUrl('icons.css')];
    }
};

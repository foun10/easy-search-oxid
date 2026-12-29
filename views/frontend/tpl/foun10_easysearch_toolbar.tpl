[{*
    The button that opens the filter panel. Place it above the product grid, on
    every page that includes foun10_easysearch_panel.tpl.

    The badge is the only place the number of active filters appears while the
    panel is shut, which is most of the time. Without it a customer who filtered,
    closed the panel and scrolled has no way to tell a short result list from a
    filtered one.

    method_exists, because the locator row this is hooked into is also rendered
    by listings the module does not extend, such as a recommendation list - and
    calling a missing method there takes the page down.
*}]
[{if $oView|method_exists:"getFoun10Facets" && $oView->hasFoun10Facets()}]
    [{assign var="foun10FilterCount" value=$oView->getFoun10ActiveFilterCount()}]
    <div class="foun10-search-toolbar">
        <button class="foun10-facets__toggle btn btn-outline-dark btn-sm" type="button"
                data-foun10-panel-open="searchFacets" aria-controls="searchFacets" aria-expanded="false">
            <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M1 4h6m4 0h4M1 12h2m4 0h8"/><circle cx="9" cy="4" r="2"/><circle cx="5" cy="12" r="2"/></svg>
            <span>[{oxmultilang ident="FOUN10_EASYSEARCH_FILTER"}]</span>
            [{if $foun10FilterCount}]
                <span class="foun10-facets__badge">[{$foun10FilterCount}]</span>
            [{/if}]
        </button>
    </div>
[{/if}]

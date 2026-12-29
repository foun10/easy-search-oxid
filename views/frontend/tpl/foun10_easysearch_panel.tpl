[{*
    The filter panel, as a drawer from the right.

    Include it once on any page that lists products - the search results, a
    category, a manufacturer. All three controllers carry the same facet methods,
    so this template does not care which one included it.

    A drawer at every breakpoint rather than a sidebar on desktop: one control
    opens everything that narrows the list, and the same markup then serves every
    listing page without a second layout to keep in step. The button that opens
    it is in foun10_easysearch_toolbar.tpl.

    The drawer is the module's own - Bootstrap 3 and 4, which the OXID 6 themes
    are built on, have none. facets.js opens it for [data-foun10-panel-open] and
    closes it for [data-foun10-panel-close], the backdrop and Escape. No jQuery.
*}]
[{if $oView|method_exists:"getFoun10Facets" && $oView->hasFoun10Facets()}]
    <div class="foun10-panel__backdrop" data-foun10-panel-close hidden></div>

    <div class="foun10-panel foun10-facets__sheet" id="searchFacets"
         role="dialog" aria-modal="true" tabindex="-1" aria-labelledby="searchFacetsLabel">

        <div class="foun10-panel__head">
            <h2 class="foun10-panel__title" id="searchFacetsLabel">[{oxmultilang ident="FOUN10_EASYSEARCH_FILTER"}]</h2>

            <div class="foun10-facets__sheet-actions">
                [{if $oView->hasFoun10ActiveFilters()}]
                    <a href="[{$oView->getFoun10FilterResetUrl()|escape:"html"}]" rel="nofollow"
                       class="foun10-facets__reset">[{oxmultilang ident="FOUN10_EASYSEARCH_FILTER_RESET"}]</a>
                [{/if}]

                <button type="button" class="foun10-panel__close" data-foun10-panel-close
                        aria-label="[{oxmultilang ident="FOUN10_EASYSEARCH_CLOSE"}]">&times;</button>
            </div>
        </div>

        <div class="foun10-panel__body foun10-facets__sheet-body">
            [{include file="foun10_easysearch_facets.tpl"}]
        </div>

        <div class="foun10-facets__apply">
            [{* The one navigation of the whole interaction. Its label carries the
                count the endpoint last reported, and the script rewrites it on
                every change. %s in the translation is replaced with it. *}]
            <button type="button" class="foun10-facets__apply-button btn btn-primary">[{oxmultilang ident="FOUN10_EASYSEARCH_SHOW_RESULTS" args=$oView->getArticleCount()}]</button>
        </div>
    </div>

    [{* The stylesheet only touches the module's own foun10-* classes - drop this
        line once you style the panel yourself. *}]
    [{oxstyle include=$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/css/frontend.css')}]
    [{oxscript include=$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/js/facets.js')}]

    [{* context is not optional. It carries what page the panel belongs to - the
        search term, the category or manufacturer id, a price range - and the
        endpoint answers for the wrong scope without it.

        json_encode rather than hand-quoting, so a label containing an apostrophe
        cannot break the call, and neither can a search term containing a tag:
        json_encode writes the slash of a closing script tag as \/. *}]
    [{capture assign="foun10FacetCall"}]
        foun10InitFacets({
            panelId: "searchFacets",
            url: [{$oViewConf->getFoun10FacetUrl()|json_encode}],
            context: [{$oView->getFoun10FacetContext()|@json_encode:$smarty.const.JSON_FORCE_OBJECT}],
            labels: { showResults: [{"FOUN10_EASYSEARCH_SHOW_RESULTS"|oxmultilangassign|json_encode}] }
        });
    [{/capture}]
    [{oxscript add=$foun10FacetCall}]
[{/if}]

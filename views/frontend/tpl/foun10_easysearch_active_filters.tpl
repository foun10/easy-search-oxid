[{*
    A row of removable chips above the result list, one per selected facet value.

    These are links, unlike the values inside the panel, and that is not an
    inconsistency. In the panel the customer assembles a selection and the apply
    button navigates once; here a click is the whole interaction - switch this
    one value off - so a plain link is exactly right, and it works with no
    JavaScript at all.

    Render it outside whatever "did we find anything" branch your listing has. A
    filter combination that matches nothing is precisely when the customer needs
    to see and undo what they picked; hiding the chips there leaves them on an
    empty page with no way back except the browser button.
*}]
[{if $oView|method_exists:"getFoun10Facets" && $oView->hasFoun10ActiveFilters()}]
    <div class="foun10-active-filters">
        [{foreach from=$oView->getFoun10Facets() item="facet"}]
            [{foreach from=$facet->getSelectedValues() item="value"}]
                [{assign var="colorHexCode" value=$value->getHexCode()}]
                [{assign var="toggleUrl" value=$oView->getFoun10FilterToggleUrl($facet->getAttributeId(), $value->getValueId())}]

                <a href="[{$toggleUrl|escape:"html"}]"
                   rel="nofollow"
                   class="foun10-active-filter"
                   title="[{$facet->getTitle()|escape:"html"}]: [{$value->getLabel()|escape:"html"}]">
                    <span class="foun10-active-filter__facet">[{$facet->getTitle()|escape:"html"}]:</span>

                    [{if $colorHexCode}]
                        <span class="foun10-active-filter__swatch"
                              style="background-color: [{$colorHexCode|escape:"html"}];"></span>
                    [{/if}]

                    <span class="foun10-active-filter__value">[{$value->getLabel()|escape:"html"}]</span>

                    [{* A real character rather than an icon, so the chip keeps
                        its remove affordance in every theme. *}]
                    <span class="foun10-active-filter__remove" aria-hidden="true">&times;</span>
                </a>
            [{/foreach}]
        [{/foreach}]

        <a href="[{$oView->getFoun10FilterResetUrl()|escape:"html"}]" rel="nofollow"
           class="foun10-active-filters__reset">
            [{oxmultilang ident="FOUN10_EASYSEARCH_FILTER_RESET_ALL"}]
        </a>
    </div>
[{/if}]

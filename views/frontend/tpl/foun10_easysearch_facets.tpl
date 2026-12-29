[{*
    The facet groups, included by foun10_easysearch_panel.tpl - the panel is what
    gives these an id, an apply button and the script.

    Values are not links. That is the one thing to keep if you rewrite everything
    else here. The panel collects the selection in the DOM and navigates exactly
    once, when the customer presses apply; a link per value is a second,
    competing navigation path.

    The classes carrying behaviour are not decoration. facets.js finds the parts
    through them and builds the same structure itself for values that were not in
    the server's markup:

        .foun10-facet[data-facet-id]   one filter group
        .foun10-facet__values          where its values live
        [data-value]                   one value; .active = selected
        .foun10-facet__selected        the per-group count badge

    A value is a colour tile exactly when it carries a hex code. That rule lives
    here and in createValue() in facets.js, and the two have to agree.
*}]
<div class="foun10-facets">
    [{foreach from=$oView->getFoun10Facets() item="facet"}]
        <div class="foun10-facet" data-facet-id="[{$facet->getAttributeId()|escape:"html"}]">
            <div class="foun10-facet__head">
                <span class="foun10-facet__title">[{$facet->getTitle()|escape:"html"}]</span>

                [{* Always rendered, hidden while empty: the script counts the
                    selection client side and needs somewhere to write it. *}]
                <span class="foun10-facet__selected"[{if !$facet->hasSelection()}] hidden[{/if}]>[{$facet->getSelectedValues()|@count}]</span>
            </div>

            <div class="foun10-facet__values variant-select">
                [{foreach from=$facet->getValues() item="value"}]
                    [{assign var="colorHexCode" value=$value->getHexCode()}]
                    [{* A value that leads nowhere is rendered but hidden, never
                        struck through. It keeps its data-value, because the
                        script brings it back the moment another selection makes
                        it reachable. *}]
                    <span class="foun10-facet__value variant-select__item[{if $colorHexCode}] foun10-facet__value--color color-tile[{/if}][{if $value->isSelected()}] active[{/if}]"
                          [{if !$value->isSelectable() && !$value->isSelected()}]hidden[{/if}]
                          data-value="[{$value->getValueId()|escape:"html"}]"
                          role="button"
                          tabindex="0"
                          aria-pressed="[{if $value->isSelected()}]true[{else}]false[{/if}]"
                          aria-label="[{$facet->getTitle()|escape:"html"}]: [{$value->getLabel()|escape:"html"}]"
                          title="[{$value->getLabel()|escape:"html"}]"
                          [{if $colorHexCode}]style="background-color: [{$colorHexCode|escape:"html"}];"[{/if}]>[{if $colorHexCode}]&nbsp;[{else}]<span class="foun10-facet__label">[{$value->getLabel()|escape:"html"}]</span>[{/if}]</span>
                [{/foreach}]
            </div>
        </div>
    [{/foreach}]
</div>

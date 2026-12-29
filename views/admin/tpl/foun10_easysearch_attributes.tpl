[{*
    foun10 -> Suche -> Attribute

    Two lists, dragged between: attributes that are not configured, and those
    that are. The two roles are NOT two lists - an attribute is very often both
    a filter and searchable - so each configured row carries its own pair of
    checkboxes.

    Order within the configured list decides the order the filter sidebar
    renders, which is why only that list is sortable.

    Smarty escapes nothing by itself: every value from the catalogue or from the
    form goes through |escape.
*}]
[{include file="headitem.tpl" title="FOUN10_EASYSEARCH_ADMIN_HEADLINE"|oxmultilangassign box="foun10-admin-box"}]

[{* Bump when the css or js below changes - the urls are otherwise static, so a
    browser keeps the old file. *}]
[{assign var="assetVersion" value="1"}]

<link href="[{$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/css/admin.css')}]?v=[{$assetVersion}]" rel="stylesheet">

[{assign var="displayModes" value=$oView->getDisplayModes()}]
[{assign var="languages" value=$oView->getLanguages()}]

<div class="foun10-admin">
    <h1>[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_HEADLINE"}]</h1>
    <p class="foun10-admin__intro">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_INTRO"}]</p>

    <form name="myedit" id="foun10EasySearchAttributeForm" method="post" action="[{$oViewConf->getSelfLink()}]">
        [{$oViewConf->getHiddenSid()}]
        <input type="hidden" name="cl" value="foun10easysearchattributes">
        <input type="hidden" name="fnc" value="save">

        [{* Written by the script on every change; order carries the sidebar order *}]
        <input type="hidden" name="order" id="foun10OrderIds" value="">
        <input type="hidden" name="facets" id="foun10FacetIds" value="">
        <input type="hidden" name="searchable" id="foun10EasySearchableIds" value="">

        <div class="foun10-admin__columns">
            <div class="foun10-admin__column">
                <h2 class="foun10-admin__column-title">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_UNUSED"}]</h2>
                <p class="foun10-admin__column-hint">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_UNUSED_HINT"}]</p>

                <ul class="foun10-admin__list" data-list="unused">
                    [{foreach from=$oView->getUnusedAttributes() item="item"}]
                        <li class="foun10-admin__item" draggable="true" data-id="[{$item.id|escape:"html"}]">
                            <span class="foun10-admin__grip" aria-hidden="true">&#x283F;</span>
                            <span class="foun10-admin__text">
                                <span class="foun10-admin__label">[{$item.title|escape:"html"}]</span>
                                [{if $item.sample}]
                                    <span class="foun10-admin__sample" title="[{$item.sample|escape:"html"}]">[{$item.sample|escape:"html"}]</span>
                                [{/if}]
                            </span>
                        </li>
                    [{foreachelse}]
                        <li class="foun10-admin__empty">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_EMPTY"}]</li>
                    [{/foreach}]
                </ul>
            </div>

            <div class="foun10-admin__column foun10-admin__column--wide">
                <h2 class="foun10-admin__column-title">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_CONFIGURED"}]</h2>
                <p class="foun10-admin__column-hint">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_CONFIGURED_HINT"}]</p>

                [{* The script rebuilds a configured row when one is dragged in, so
                    everything it needs to render - the role labels, the display
                    options, the languages a label can be given in - is handed to
                    it as data on the list rather than duplicated in JS. *}]
                <ul class="foun10-admin__list foun10-admin__list--configured" data-list="configured"
                    data-label-facet="[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_ROLE_FACET"}]"
                    data-label-searchable="[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_ROLE_SEARCHABLE"}]"
                    data-label-display="[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_DISPLAY"}]"
                    data-label-title="[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_LABEL"}]"
                    data-title-placeholder="[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_LABEL_PLACEHOLDER"}]"
                    data-displays="[{$displayModes|@json_encode|escape:"html"}]"
                    data-languages="[{$languages|@json_encode|escape:"html"}]">
                    [{foreach from=$oView->getConfiguredAttributes() item="item"}]
                        <li class="foun10-admin__item foun10-admin__item--configured"
                            draggable="true" data-id="[{$item.id|escape:"html"}]">
                            <span class="foun10-admin__grip" aria-hidden="true">&#x283F;</span>
                            <span class="foun10-admin__text">
                                <span class="foun10-admin__label">[{$item.title|escape:"html"}]</span>
                                [{if $item.sample}]
                                    <span class="foun10-admin__sample" title="[{$item.sample|escape:"html"}]">[{$item.sample|escape:"html"}]</span>
                                [{/if}]
                            </span>

                            <span class="foun10-admin__roles">
                                <label class="foun10-admin__role">
                                    <input type="checkbox" data-role="facet"[{if $item.facet}] checked[{/if}]>
                                    [{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_ROLE_FACET"}]
                                </label>

                                <label class="foun10-admin__role">
                                    <input type="checkbox" data-role="searchable"[{if $item.searchable}] checked[{/if}]>
                                    [{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_ROLE_SEARCHABLE"}]
                                </label>
                            </span>

                            [{* Named fields rather than another comma separated
                                hidden list: a label is free text and would break
                                any delimiter chosen for it. *}]
                            <span class="foun10-admin__config">
                                <label class="foun10-admin__config-field">
                                    <span class="foun10-admin__config-label">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_DISPLAY"}]</span>

                                    <select name="display[[{$item.id|escape:"html"}]]" class="foun10-admin__display">
                                        [{foreach from=$displayModes item="mode"}]
                                            <option value="[{$mode.value|escape:"html"}]"[{if $mode.value == $item.display}] selected[{/if}]>
                                                [{$mode.label|escape:"html"}]
                                            </option>
                                        [{/foreach}]
                                    </select>
                                </label>

                                [{foreach from=$languages item="language"}]
                                    [{assign var="languageId" value=$language.id}]
                                    <label class="foun10-admin__config-field">
                                        <span class="foun10-admin__config-label">
                                            [{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_LABEL"}] [{$language.label|escape:"html"}]
                                        </span>

                                        <input type="text" name="title[[{$item.id|escape:"html"}]][[{$languageId}]]"
                                               class="foun10-admin__title"
                                               value="[{$item.labels.$languageId|default:""|escape:"html"}]"
                                               placeholder="[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_LABEL_PLACEHOLDER"}]">
                                    </label>
                                [{/foreach}]
                            </span>
                        </li>
                    [{foreachelse}]
                        <li class="foun10-admin__empty">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_EMPTY"}]</li>
                    [{/foreach}]
                </ul>
            </div>
        </div>

        <div class="foun10-admin__actions">
            <button type="submit" class="foun10-admin__save" id="foun10Save">
                [{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_SAVE"}]
            </button>

            [{* Only the phases this screen's settings actually affect: which
                attributes are facets is written into the documents, and the
                dictionary is derived from them. The full rebuild lives on the
                index screen. *}]
            <button type="button" class="foun10-admin__reindex" data-reindex data-cl="foun10easysearchattributes"
                    data-url="[{$oViewConf->getSelfLink()}]"
                    data-langs="[{$oView->getReindexScopes()|@json_encode|escape:"html"}]"
                    data-phases="clear,index,dictionary">
                [{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_REINDEX"}]
            </button>

            <span class="foun10-admin__hint">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_REINDEX_HINT"}]</span>
        </div>
    </form>

    [{* Shown while the browser waits for the saved page to come back *}]
    <div class="foun10-modal" id="foun10SaveOverlay" hidden>
        <div class="foun10-modal__box foun10-modal__box--busy" role="status" aria-live="polite">
            <span class="foun10-spinner" aria-hidden="true"></span>

            <div>
                <h2 class="foun10-modal__title">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_SAVING"}]</h2>
                <p class="foun10-modal__note">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_SAVING_NOTE"}]</p>
            </div>
        </div>
    </div>

    [{* The scripts have to be loaded before the partial, which calls into them. *}]
    <script src="[{$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/js/admin-attributes.js')}]?v=[{$assetVersion}]"></script>
    <script src="[{$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/js/admin-reindex.js')}]?v=[{$assetVersion}]"></script>

    [{include file="foun10_easysearch_reindex_modal.tpl"}]
</div>

[{include file="bottomitem.tpl"}]

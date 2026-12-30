[{*
    foun10 -> Suche -> Synonyme

    One table of rules for one shop and one language. The language selector
    reloads the screen, because the rules of a language are a separate list.

    Rows are plain form fields named rules[n][...]. PHP rebuilds them as an
    array in document order, so removing a row is just removing an element -
    nothing has to be renumbered, and the indices only need to stay unique.

    Smarty escapes nothing by itself: the handed over term comes from the report
    screen, and the report screen shows what customers typed.
*}]
[{include file="headitem.tpl" title="FOUN10_EASYSEARCH_SYNONYM_HEADLINE"|oxmultilangassign box="foun10-admin-box"}]

[{assign var="assetVersion" value="1"}]

<link href="[{$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/css/admin.css')}]?v=[{$assetVersion}]" rel="stylesheet">

[{assign var="savedCount" value=$oView->getSavedCount()}]
[{assign var="editLangId" value=$oView->getEditLanguageId()}]
[{assign var="handedOver" value=$oView->getHandedOverTerm()}]
[{assign var="types" value=$oView->getTypes()}]

<div class="foun10-admin">
    <h1>[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_HEADLINE"}]</h1>
    <p class="foun10-admin__intro">[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_INTRO"}]</p>

    [{if $handedOver !== ""}]
        <p class="foun10-admin__saved">
            [{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_PREFILLED" args=$handedOver|escape:"html"}]
        </p>
    [{/if}]

    [{if $savedCount !== null}]
        <p class="foun10-admin__saved">
            [{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_SAVED" args=$savedCount}]
        </p>
    [{/if}]

    [{if $oView->isUnpublished()}]
        <p class="foun10-admin__note">
            <strong>[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_UNPUBLISHED"}]</strong>
        </p>
    [{/if}]

    <form name="myedit" id="foun10SynonymForm" method="post" action="[{$oViewConf->getSelfLink()}]">
        [{$oViewConf->getHiddenSid()}]
        <input type="hidden" name="cl" value="foun10easysearchsynonyms">
        <input type="hidden" name="fnc" value="save">
        <input type="hidden" name="synonymLang" value="[{$editLangId}]">

        <div class="foun10-admin__toolbar">
            <label class="foun10-admin__language">
                [{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_LANGUAGE"}]

                <select id="foun10SynonymLanguage">
                    [{foreach from=$oView->getLanguages() item="language"}]
                        <option value="[{$language.id}]"[{if $language.id == $editLangId}] selected[{/if}]>
                            [{$language.label|escape:"html"}]
                        </option>
                    [{/foreach}]
                </select>
            </label>

            <span class="foun10-admin__hint">[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_LANGUAGE_HINT"}]</span>
        </div>

        <table class="foun10-rules" id="foun10SynonymRules">
            <thead>
                <tr>
                    <th class="foun10-rules__col-type">[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_TYPE"}]</th>
                    <th class="foun10-rules__col-term">[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_TERM"}]</th>
                    <th>[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_SYNONYMS"}]</th>
                    <th class="foun10-rules__col-active">[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_ACTIVE"}]</th>
                    <th class="foun10-rules__col-remove"><span class="foun10-rules__sr">[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_REMOVE"}]</span></th>
                </tr>
            </thead>

            <tbody>
                [{foreach from=$oView->getRules() item="rule" name="rules"}]
                    [{assign var="index" value=$smarty.foreach.rules.index}]
                    <tr class="foun10-rules__row">
                        <td>
                            <select name="rules[[{$index}]][type]" class="foun10-rules__type">
                                [{foreach from=$types item="type"}]
                                    <option value="[{$type.value|escape:"html"}]"[{if $type.value == $rule.type}] selected[{/if}]>
                                        [{$type.label|escape:"html"}]
                                    </option>
                                [{/foreach}]
                            </select>
                        </td>

                        <td>
                            <input type="text" name="rules[[{$index}]][term]" value="[{$rule.term|escape:"html"}]"
                                   placeholder="[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_TERM_PLACEHOLDER"}]">
                        </td>

                        <td>
                            <input type="text" name="rules[[{$index}]][synonyms]" value="[{$rule.synonyms|escape:"html"}]"
                                   placeholder="[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_SYNONYMS_PLACEHOLDER"}]">
                        </td>

                        <td class="foun10-rules__center">
                            [{* The hidden field is what actually posts: a cleared
                                checkbox sends nothing, and the row would come back
                                active on every save. *}]
                            <input type="hidden" name="rules[[{$index}]][active]" value="[{if $rule.active}]1[{else}]0[{/if}]">
                            <input type="checkbox" class="foun10-rules__active"[{if $rule.active}] checked[{/if}]>
                        </td>

                        <td class="foun10-rules__center">
                            <button type="button" class="foun10-rules__remove"
                                    title="[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_REMOVE"}]">&times;</button>
                        </td>
                    </tr>
                [{/foreach}]
            </tbody>
        </table>

        <div class="foun10-admin__actions">
            <button type="submit" class="foun10-admin__save" id="foun10SynonymSave">
                [{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_SAVE"}]
            </button>

            <button type="button" class="foun10-admin__reindex" id="foun10SynonymAdd">
                [{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_ADD"}]
            </button>

            <span class="foun10-admin__hint">[{oxmultilang ident="FOUN10_EASYSEARCH_SYNONYM_NO_REINDEX"}]</span>
        </div>
    </form>

    [{* Shown while the browser waits for the saved page to come back. *}]
    <div class="foun10-modal" id="foun10SynonymSaveOverlay" hidden>
        <div class="foun10-modal__box foun10-modal__box--busy" role="status" aria-live="polite">
            <span class="foun10-spinner" aria-hidden="true"></span>

            <div>
                <h2 class="foun10-modal__title">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_SAVING"}]</h2>
            </div>
        </div>
    </div>

    <script src="[{$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/js/admin-synonyms.js')}]?v=[{$assetVersion}]"></script>
    <script>
        foun10InitSynonyms({
            labels: {
                unsaved: [{"FOUN10_EASYSEARCH_SYNONYM_UNSAVED"|oxmultilangassign|json_encode}]
            }
        });
    </script>
</div>

[{include file="bottomitem.tpl"}]

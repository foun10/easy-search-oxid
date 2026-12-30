[{*
    foun10 -> Suche -> Index

    What the index currently holds for one language, and the buttons to rebuild
    it.

    Language is a switch rather than a column, because the buttons act on the
    selected one. A table listing every language beside buttons that rebuild a
    single scope would invite exactly the wrong conclusion.

    Each button names the phases it drives through data-phases, and is described
    by what has to have changed for you to need it - not by which tables it
    touches.
*}]
[{include file="headitem.tpl" title="FOUN10_EASYSEARCH_INDEX_HEADLINE"|oxmultilangassign box="foun10-admin-box"}]

[{assign var="assetVersion" value="1"}]

<link href="[{$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/css/admin.css')}]?v=[{$assetVersion}]" rel="stylesheet">

[{assign var="status" value=$oView->getIndexStatus()}]
[{assign var="editLangId" value=$oView->getEditLanguageId()}]
[{assign var="phaseSets" value=$oView->getPhaseSets()}]
[{assign var="never" value="FOUN10_EASYSEARCH_INDEX_NEVER"|oxmultilangassign}]

<div class="foun10-admin">
    <h1>[{oxmultilang ident="FOUN10_EASYSEARCH_INDEX_HEADLINE"}]</h1>
    <p class="foun10-admin__intro">[{oxmultilang ident="FOUN10_EASYSEARCH_INDEX_INTRO"}]</p>

    [{* Its own form so the switch can post rather than build a URL: the form
        already carries the session token and the class, and an empty fnc means
        the controller renders instead of doing anything. *}]
    <form name="myedit" id="foun10IndexForm" method="post" action="[{$oViewConf->getSelfLink()}]">
        [{$oViewConf->getHiddenSid()}]
        <input type="hidden" name="cl" value="foun10easysearchreindex">
        <input type="hidden" name="fnc" value="">
        <input type="hidden" name="indexLang" value="[{$editLangId}]">

        <div class="foun10-admin__toolbar">
            <label class="foun10-admin__language">
                [{oxmultilang ident="FOUN10_EASYSEARCH_INDEX_LANGUAGE"}]

                <select data-language-switch>
                    [{foreach from=$oView->getLanguages() item="language"}]
                        <option value="[{$language.id}]"[{if $language.id == $editLangId}] selected[{/if}]>
                            [{$language.name|escape:"html"}]
                        </option>
                    [{/foreach}]
                </select>
            </label>

            <span class="foun10-admin__hint">[{oxmultilang ident="FOUN10_EASYSEARCH_INDEX_LANGUAGE_HINT"}]</span>
        </div>
    </form>

    [{if $status.error}]
        <p class="foun10-admin__note">
            <strong>[{oxmultilang ident="FOUN10_EASYSEARCH_INDEX_UNREACHABLE"}]</strong> [{$status.error|escape:"html"}]
        </p>
    [{/if}]

    <table class="foun10-rules foun10-status">
        <thead>
            <tr>
                <th>[{oxmultilang ident="FOUN10_EASYSEARCH_INDEX_DOCUMENTS"}]</th>
                <th>[{oxmultilang ident="FOUN10_EASYSEARCH_INDEX_CATEGORIES"}]</th>
                <th>[{oxmultilang ident="FOUN10_EASYSEARCH_INDEX_TERMS"}]</th>
            </tr>
        </thead>

        <tbody>
            <tr class="foun10-rules__row">
                [{* The count carries the timestamp underneath: a scope that was
                    never built has no timestamp to show, and "0" is the answer. *}]
                <td>
                    <span class="foun10-status__count">[{if $status.error}]?[{else}][{$status.documents}][{/if}]</span>
                    <span class="foun10-status__when">[{if !$status.error}][{$status.documentsAt|default:$never}][{/if}]</span>
                </td>

                <td>
                    <span class="foun10-status__count">[{if $status.error}]?[{else}][{$status.categories}][{/if}]</span>
                    <span class="foun10-status__when">[{if !$status.error}][{$status.categoriesAt|default:$never}][{/if}]</span>
                </td>

                <td>
                    <span class="foun10-status__count">[{$status.terms}]</span>
                    <span class="foun10-status__when">[{$status.termsAt|default:$never}]</span>
                </td>
            </tr>
        </tbody>
    </table>

    <div class="foun10-tasks">
        [{include file="foun10_easysearch_index_task.tpl" phases=$phaseSets.categories buttonClass="foun10-admin__reindex" isFull=false
            label="FOUN10_EASYSEARCH_INDEX_RUN_CATEGORIES" when="FOUN10_EASYSEARCH_INDEX_WHEN_CATEGORIES" takes="FOUN10_EASYSEARCH_INDEX_TAKES_SECONDS"}]
        [{include file="foun10_easysearch_index_task.tpl" phases=$phaseSets.dictionary buttonClass="foun10-admin__reindex" isFull=false
            label="FOUN10_EASYSEARCH_INDEX_RUN_DICTIONARY" when="FOUN10_EASYSEARCH_INDEX_WHEN_DICTIONARY" takes="FOUN10_EASYSEARCH_INDEX_TAKES_SHORT"}]
        [{include file="foun10_easysearch_index_task.tpl" phases=$phaseSets.products buttonClass="foun10-admin__reindex" isFull=false
            label="FOUN10_EASYSEARCH_INDEX_RUN_PRODUCTS" when="FOUN10_EASYSEARCH_INDEX_WHEN_PRODUCTS" takes="FOUN10_EASYSEARCH_INDEX_TAKES_LONG"}]
        [{include file="foun10_easysearch_index_task.tpl" phases=$phaseSets.full buttonClass="foun10-admin__save" isFull=true
            label="FOUN10_EASYSEARCH_INDEX_RUN_FULL" when="FOUN10_EASYSEARCH_INDEX_WHEN_FULL" takes="FOUN10_EASYSEARCH_INDEX_TAKES_LONG"}]
    </div>

    [{* The other half of the question: what does NOT need a rebuild. *}]
    <p class="foun10-admin__note">[{oxmultilang ident="FOUN10_EASYSEARCH_INDEX_NO_REBUILD"}]</p>

    [{* The script has to be loaded before the partial, which calls into it. *}]
    <script src="[{$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/js/admin-reindex.js')}]?v=[{$assetVersion}]"></script>

    [{include file="foun10_easysearch_reindex_modal.tpl"}]
</div>

[{include file="bottomitem.tpl"}]

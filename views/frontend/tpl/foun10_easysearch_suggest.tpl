[{*
    The container the suggest dropdown is built into, plus the call that starts
    it. Include it inside your theme's search form, next to the input.

    Only the container and the initialisation: the theme's form, input and button
    stay untouched. suggest.js watches the input by id - searchParam is OXID's own
    name for it, which every theme derived from the standard ones keeps. Pass
    inputId="..." to the include if yours is called something else.
*}]
[{if $oViewConf->isFoun10SuggestActive()}]
    [{oxstyle include=$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/css/frontend.css')}]
    [{oxscript include=$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/js/suggest.js')}]

    <div id="foun10Suggest" class="foun10-suggest" role="listbox" hidden></div>

    [{capture assign="foun10SuggestCall"}]
        foun10InitSuggest({
            suggestId: "foun10Suggest",
            inputId: [{$inputId|default:"searchParam"|json_encode}],
            url: [{$oViewConf->getFoun10SuggestUrl()|json_encode}],
            param: [{$oViewConf->getFoun10SuggestParam()|json_encode}],
            minLength: [{$oViewConf->getFoun10SuggestMinLength()}],
            delay: [{$oViewConf->getFoun10SuggestDelay()}],
            labels: {
                terms: [{"FOUN10_EASYSEARCH_SUGGEST_TERMS"|oxmultilangassign|json_encode}],
                products: [{"FOUN10_EASYSEARCH_SUGGEST_PRODUCTS"|oxmultilangassign|json_encode}],
                categories: [{"FOUN10_EASYSEARCH_SUGGEST_CATEGORIES"|oxmultilangassign|json_encode}],
                all: [{"FOUN10_EASYSEARCH_SUGGEST_ALL"|oxmultilangassign|json_encode}]
            }
        });
    [{/capture}]
    [{oxscript add=$foun10SuggestCall}]
[{/if}]

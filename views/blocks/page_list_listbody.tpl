[{* The chips again, for a filter that matched nothing: the theme renders this
    whole body only when there are articles. *}]
[{if !$oView->getArticleCount()}]
    [{include file="foun10_easysearch_active_filters.tpl"}]
[{/if}]
[{$smarty.block.parent}]
[{include file="foun10_easysearch_panel.tpl"}]

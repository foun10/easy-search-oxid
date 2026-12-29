[{* The theme renders its locator row only when there are results. An empty result
    is precisely when a customer has to see and undo what they picked, so the
    chips come from here in that case and from search_top_listlocator otherwise. *}]
[{if !$oView->getArticleCount()}]
    [{include file="foun10_easysearch_active_filters.tpl"}]
[{/if}]
[{$smarty.block.parent}]
[{include file="foun10_easysearch_panel.tpl"}]

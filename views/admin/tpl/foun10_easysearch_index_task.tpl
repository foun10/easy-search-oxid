[{*
    One row on the index screen: a button, how long it takes, when it is needed.

    Expects $phases, $label, $when, $takes and $buttonClass.
*}]
<div class="foun10-tasks__row[{if $isFull}] foun10-tasks__row--full[{/if}]">
    <div class="foun10-tasks__action">
        <button type="button" class="[{$buttonClass}]" data-reindex data-cl="foun10easysearchreindex"
                data-url="[{$oViewConf->getSelfLink()}]"
                data-langs="[{$oView->getSelectedScope()|@json_encode|escape:"html"}]"
                data-phases="[{","|implode:$phases}]">
            [{oxmultilang ident=$label}]
        </button>

        <span class="foun10-tasks__takes">[{oxmultilang ident=$takes}]</span>
    </div>

    <p class="foun10-tasks__when">[{oxmultilang ident=$when}]</p>
</div>

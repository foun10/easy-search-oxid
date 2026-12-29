[{*
    The "showing results for ..." line above a corrected search.

    Small, and the one piece of markup a typo-tolerant search really should not
    ship without. When the engine corrects a query it answers for a word the
    customer did not type, and saying so is the difference between a search that
    looks clever and one that looks broken - especially when the correction is
    wrong, which is when the way back below matters.

    Deliberately no headline of its own. The theme already writes one - "40 hits
    for X" - and a second line saying the same thing is noise. If you do want the
    headline to name the corrected term, the value is
    $oView->getFoun10EffectiveSearchParam(): after an applied correction that is
    the corrected word, while the theme's getSearchParamForHtml() still returns
    what was typed. Escape it, Smarty does not.

    Only the search page carries the correction.
*}]
[{assign var="correction" value=$oView->getFoun10SearchCorrection()}]
[{if $correction}]
    <p class="foun10-correction">
        [{if $correction->isApplied()}]
            [{oxmultilang ident="FOUN10_EASYSEARCH_CORRECTION_APPLIED"}]
            <strong>[{$correction->getCorrected()|escape:"html"}]</strong>

            <a class="foun10-correction__original"
               href="[{$oView->getFoun10UncorrectedSearchUrl()|escape:"html"}]"
               rel="nofollow">
                [{oxmultilang ident="FOUN10_EASYSEARCH_CORRECTION_INSTEAD"}]
                <strong>[{$correction->getOriginal()|escape:"html"}]</strong>
            </a>
        [{else}]
            [{* The typed word found something, but a near one would find more.
                An offer rather than a correction, so the current result stays. *}]
            [{oxmultilang ident="FOUN10_EASYSEARCH_CORRECTION_SUGGESTED"}]
            <a href="[{$oViewConf->getSelfActionLink()}]cl=search&amp;searchparam=[{$correction->getCorrected()|escape:"url"}]">
                <strong>[{$correction->getCorrected()|escape:"html"}]</strong>
            </a>
        [{/if}]
    </p>
[{/if}]

[{*
    foun10 -> Suche -> Auswertung

    Read only. What was searched, how often, and what found nothing.

    The toolbar is one form that posts back to this screen - the same pattern as
    the index screen, so the session token and the class come along without
    building a URL by hand. Nothing here has an fnc: every control only changes
    what is shown.

    Every term on this page goes through |escape, without exception. The search
    box is a public form field and its contents end up in these tables, and
    Smarty escapes nothing by itself; the filter that keeps payloads out of the
    table is a courtesy, escaping here is what actually makes the screen safe.
*}]
[{include file="headitem.tpl" title="FOUN10_EASYSEARCH_LOG_HEADLINE"|oxmultilangassign box="foun10-admin-box"}]

[{assign var="assetVersion" value="1"}]

<link href="[{$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/css/admin.css')}]?v=[{$assetVersion}]" rel="stylesheet">

[{assign var="summary" value=$oView->getSummary()}]
[{assign var="chart" value=$oView->getChart()}]
[{assign var="chartMax" value=$oView->getChartMax()}]
[{assign var="topTerms" value=$oView->getTopTerms()}]
[{assign var="zeroTerms" value=$oView->getZeroHitTerms()}]
[{assign var="editLangId" value=$oView->getEditLanguageId()}]
[{assign var="periodName" value=$oView->getPeriodName()}]
[{assign var="limit" value=$oView->getLimit()}]
[{assign var="showSuspicious" value=$oView->isShowingSuspicious()}]
[{assign var="selfLink" value=$oViewConf->getSelfLink()}]

<div class="foun10-admin">
    <h1>[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_HEADLINE"}]</h1>
    <p class="foun10-admin__intro">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_INTRO"}]</p>

    <form name="myedit" id="foun10LogForm" method="post" action="[{$selfLink}]">
        [{$oViewConf->getHiddenSid()}]
        <input type="hidden" name="cl" value="foun10easysearchlog">
        <input type="hidden" name="fnc" value="">
        <input type="hidden" name="logLang" value="[{$editLangId}]">

        <div class="foun10-admin__toolbar">
            <label class="foun10-admin__language">
                [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_PERIOD"}]

                <select name="logPeriod" data-reload>
                    [{foreach from=$oView->getPeriods() item="period"}]
                        <option value="[{$period.value|escape:"html"}]"[{if $period.value == $periodName}] selected[{/if}]>
                            [{$period.label|escape:"html"}]
                        </option>
                    [{/foreach}]
                </select>
            </label>

            <label class="foun10-admin__language">
                [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_LANGUAGE"}]

                <select data-language-switch>
                    [{foreach from=$oView->getLanguages() item="language"}]
                        <option value="[{$language.id}]"[{if $language.id == $editLangId}] selected[{/if}]>
                            [{$language.name|escape:"html"}]
                        </option>
                    [{/foreach}]
                </select>
            </label>

            <label class="foun10-admin__language">
                [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_LIMIT"}]

                <select name="logLimit" data-reload>
                    [{foreach from=$oView->getLimits() item="value"}]
                        <option value="[{$value}]"[{if $value == $limit}] selected[{/if}]>[{$value}]</option>
                    [{/foreach}]
                </select>
            </label>

            <label class="foun10-admin__toggle">
                <input type="checkbox" name="showSuspicious" value="1" data-reload[{if $showSuspicious}] checked[{/if}]>
                [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_SHOW_SUSPICIOUS"}]
            </label>
        </div>
    </form>

    [{if $summary.searches == 0}]
        <p class="foun10-admin__note">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_EMPTY"}]</p>
    [{else}]
        <div class="foun10-kpi">
            <div class="foun10-kpi__card">
                <span class="foun10-kpi__value">[{$oView->formatNumber($summary.searches)}]</span>
                <span class="foun10-kpi__label">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_KPI_SEARCHES"}]</span>
                <span class="foun10-kpi__hint">[{$oView->getPeriodLabel()|escape:"html"}]</span>
            </div>

            <div class="foun10-kpi__card">
                <span class="foun10-kpi__value">[{$oView->formatNumber($summary.terms)}]</span>
                <span class="foun10-kpi__label">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_KPI_TERMS"}]</span>
                <span class="foun10-kpi__hint">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_KPI_TERMS_HINT"}]</span>
            </div>

            <div class="foun10-kpi__card foun10-kpi__card--warn">
                <span class="foun10-kpi__value">[{$oView->formatNumber($summary.zeroSearches)}]</span>
                <span class="foun10-kpi__label">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_KPI_ZERO"}]</span>
                <span class="foun10-kpi__hint">[{$summary.zeroShare}] %</span>
            </div>

            <div class="foun10-kpi__card foun10-kpi__card--warn">
                <span class="foun10-kpi__value">[{$oView->formatNumber($summary.zeroTerms)}]</span>
                <span class="foun10-kpi__label">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_KPI_ZERO_TERMS"}]</span>
                <span class="foun10-kpi__hint">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_KPI_ZERO_TERMS_HINT"}]</span>
            </div>
        </div>

        [{* Bars rather than a line: the series is a count per day, and a line
            between two days suggests values in between that were never measured.
            The red part of each bar is the share of that day's searches that
            found nothing - the two numbers belong in one bar because the second
            is a part of the first. *}]
        <div class="foun10-chart">
            <div class="foun10-chart__head">
                <h2 class="foun10-chart__title">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_CHART"}]</h2>

                <span class="foun10-chart__legend">
                    <span class="foun10-chart__key foun10-chart__key--total"></span>
                    [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_SEARCHES"}]

                    <span class="foun10-chart__key foun10-chart__key--zero"></span>
                    [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_WITHOUT_HITS"}]
                </span>
            </div>

            <div class="foun10-chart__plot">
                <span class="foun10-chart__scale">[{$oView->formatNumber($chartMax)}]</span>

                <div class="foun10-chart__bars">
                    [{foreach from=$chart item="bar"}]
                        [{* number_format with an explicit point: before PHP 8 a
                            float prints with the locale's decimal comma, which
                            is not a CSS number. *}]
                        <div class="foun10-chart__slot[{if !$bar.inPeriod}] is-context[{/if}]"
                             title="[{$bar.title|escape:"html"}]">
                            <div class="foun10-chart__column">
                                <div class="foun10-chart__bar" style="height: [{$bar.height|number_format:1:".":""}]%">
                                    <span class="foun10-chart__zero" style="height: [{$bar.zeroHeight|number_format:1:".":""}]%"></span>
                                </div>
                            </div>

                            <span class="foun10-chart__label">[{$bar.label|escape:"html"}]</span>
                        </div>
                    [{/foreach}]
                </div>
            </div>

            [{if $periodName == "day"}]
                <p class="foun10-chart__note">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_CHART_CONTEXT"}]</p>
            [{/if}]
        </div>

        <div class="foun10-lists">
            <section class="foun10-lists__block">
                <h2 class="foun10-lists__title">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_TOP"}]</h2>
                <p class="foun10-lists__hint">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_TOP_HINT"}]</p>

                <table class="foun10-rules foun10-log">
                    <thead>
                        <tr>
                            <th>[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_TERM"}]</th>
                            <th class="foun10-log__number">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_COUNT"}]</th>
                            <th class="foun10-log__number">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_HITS"}]</th>
                            <th>[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_LAST_SEEN"}]</th>
                        </tr>
                    </thead>

                    <tbody>
                        [{foreach from=$topTerms item="row"}]
                            <tr>
                                <td>
                                    [{$row.term|escape:"html"}]
                                    [{if isset($row.suspicious)}]
                                        <span class="foun10-log__flag">[{$row.suspicious|escape:"html"}]</span>
                                    [{/if}]
                                </td>
                                <td class="foun10-log__number">[{$oView->formatNumber($row.searches)}]</td>
                                <td class="foun10-log__number[{if $row.hits == 0}] foun10-log__number--zero[{/if}]">
                                    [{$oView->formatNumber($row.hits)}]
                                </td>
                                <td>[{$oView->formatDate($row.lastSeen)}]</td>
                            </tr>
                        [{foreachelse}]
                            <tr><td colspan="4">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_NONE"}]</td></tr>
                        [{/foreach}]
                    </tbody>
                </table>
            </section>

            <section class="foun10-lists__block">
                <h2 class="foun10-lists__title">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_ZERO"}]</h2>
                <p class="foun10-lists__hint">
                    [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_ZERO_HINT"}]
                    [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_ZERO_STALE"}]
                </p>

                <table class="foun10-rules foun10-log">
                    <thead>
                        <tr>
                            <th>[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_TERM"}]</th>
                            <th class="foun10-log__number">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_COUNT"}]</th>
                            <th>[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_CORRECTION"}]</th>
                            <th>[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_LAST_SEEN"}]</th>
                            <th class="foun10-log__action"></th>
                        </tr>
                    </thead>

                    <tbody>
                        [{foreach from=$zeroTerms item="row"}]
                            <tr>
                                <td>
                                    [{$row.term|escape:"html"}]
                                    [{if isset($row.suspicious)}]
                                        <span class="foun10-log__flag">[{$row.suspicious|escape:"html"}]</span>
                                    [{/if}]
                                </td>
                                <td class="foun10-log__number">[{$oView->formatNumber($row.searches)}]</td>
                                <td>[{$row.corrected|escape:"html"}]</td>
                                <td>[{$oView->formatDate($row.lastSeen)}]</td>
                                <td class="foun10-log__action">
                                    [{* Its own form rather than a link: the term
                                        travels as a posted field, so nothing has
                                        to be encoded into a URL, and the session
                                        token comes along the same way it does
                                        everywhere else in the backend.

                                        A term that already has a rule keeps the
                                        button - it leads to the rule - but says
                                        so, because the row stays on this list
                                        until the word is searched again and the
                                        button would otherwise read as "the rule
                                        did not work". *}]
                                    <form method="post" action="[{$selfLink}]">
                                        [{$oViewConf->getHiddenSid()}]
                                        <input type="hidden" name="cl" value="foun10easysearchsynonyms">
                                        <input type="hidden" name="fnc" value="">
                                        <input type="hidden" name="synonymLang" value="[{$editLangId}]">
                                        <input type="hidden" name="synonymTerm" value="[{$row.term|escape:"html"}]">

                                        [{if $row.hasSynonym}]
                                            <span class="foun10-log__has-synonym">
                                                [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_SYNONYM_EXISTS"}]
                                            </span>

                                            <button type="submit" class="foun10-log__synonym">
                                                [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_EDIT_SYNONYM"}]
                                            </button>
                                        [{else}]
                                            <button type="submit" class="foun10-log__synonym">
                                                [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_MAKE_SYNONYM"}]
                                            </button>
                                        [{/if}]
                                    </form>
                                </td>
                            </tr>
                        [{foreachelse}]
                            <tr><td colspan="5">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_ZERO_NONE"}]</td></tr>
                        [{/foreach}]
                    </tbody>
                </table>
            </section>
        </div>

        [{* Read after the lists, because that is when the filter has counted. *}]
        [{assign var="suspiciousCount" value=$oView->getSuspiciousCount()}]
        [{if $suspiciousCount > 0 && !$showSuspicious}]
            <p class="foun10-admin__note">
                [{oxmultilang ident="FOUN10_EASYSEARCH_LOG_SUSPICIOUS_HIDDEN" args=$suspiciousCount}]
            </p>
        [{/if}]
    [{/if}]

    <p class="foun10-admin__note">[{oxmultilang ident="FOUN10_EASYSEARCH_LOG_PRIVACY"}]</p>
</div>

<script src="[{$oViewConf->getModuleUrl('foun10EasySearch', 'out/src/js/admin-searchlog.js')}]?v=[{$assetVersion}]"></script>

[{include file="bottomitem.tpl"}]

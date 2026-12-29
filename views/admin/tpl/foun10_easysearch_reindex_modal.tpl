[{*
    Progress modal for a reindex run, shared by both screens that can start one.

    Driven by the tick loop in out/src/js/admin-reindex.js: the script fills the
    status line and the bar, and only enables the close button once the run has
    finished or failed - closing mid-run would leave the rebuild half done with
    nothing left to continue it.
*}]
<div class="foun10-modal" id="foun10ReindexModal" hidden>
    <div class="foun10-modal__box" role="dialog" aria-modal="true" aria-labelledby="foun10ModalTitle">
        <h2 class="foun10-modal__title" id="foun10ModalTitle">
            [{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_REINDEX_RUNNING"}]
        </h2>

        [{* A spinner for phases that report no progress, a bar for the one that
            does. Showing a bar for a single call means it sits at zero and then
            jumps to full, which says less than nothing. *}]
        <div class="foun10-modal__progress">
            <span class="foun10-spinner" id="foun10ReindexSpinner" aria-hidden="true" hidden></span>
            <p class="foun10-modal__status" id="foun10ReindexStatus"></p>
        </div>

        <div class="foun10-modal__bar" id="foun10ReindexBarWrap">
            <div class="foun10-modal__bar-fill" id="foun10ReindexBar"></div>
        </div>

        <p class="foun10-modal__note">[{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_REINDEX_NOTE"}]</p>

        <div class="foun10-modal__actions">
            <button type="button" class="foun10-modal__close" id="foun10ReindexClose" disabled>
                [{oxmultilang ident="FOUN10_EASYSEARCH_ADMIN_CLOSE"}]
            </button>
        </div>
    </div>
</div>

<script>
    foun10InitReindex({
        labels: {
            progress: [{"FOUN10_EASYSEARCH_ADMIN_REINDEX_PROGRESS"|oxmultilangassign|json_encode}],
            done: [{"FOUN10_EASYSEARCH_ADMIN_REINDEX_DONE"|oxmultilangassign|json_encode}],
            doneCategories: [{"FOUN10_EASYSEARCH_ADMIN_REINDEX_DONE_CATEGORIES"|oxmultilangassign|json_encode}],
            doneDictionary: [{"FOUN10_EASYSEARCH_ADMIN_REINDEX_DONE_DICTIONARY"|oxmultilangassign|json_encode}],
            doneSimple: [{"FOUN10_EASYSEARCH_ADMIN_REINDEX_DONE_SIMPLE"|oxmultilangassign|json_encode}],
            failed: [{"FOUN10_EASYSEARCH_ADMIN_REINDEX_FAILED"|oxmultilangassign|json_encode}],
            categories: [{"FOUN10_EASYSEARCH_ADMIN_REINDEX_CATEGORIES"|oxmultilangassign|json_encode}],
            dictionary: [{"FOUN10_EASYSEARCH_ADMIN_REINDEX_DICTIONARY"|oxmultilangassign|json_encode}],
            clearing: [{"FOUN10_EASYSEARCH_ADMIN_REINDEX_CLEARING"|oxmultilangassign|json_encode}]
        }
    });
</script>

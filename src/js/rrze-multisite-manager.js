'use strict';

var rrzeMsmSiteSearchTimer = 0;
var rrzeMsmPluginSearchTimer = 0;
var rrzeMsmThemeSearchTimer = 0;
var rrzeMsmSiteMediaSearchTimer = 0;
var rrzeMsmSearchDelay = 250;
var rrzeMsmTableFilterAnnounceTimer = 0;
var rrzeMsmTableFilterAnnounceWrapper = null;

/**
 * Screen reader announcement via WordPress Core (wp.a11y.speak, script
 * dependency wp-a11y); silent if the script is missing.
 */
function rrzeMsmSpeak(message) {
    if (message && window.wp && window.wp.a11y && typeof window.wp.a11y.speak === 'function') {
        window.wp.a11y.speak(String(message), 'polite');
    }
}

/** Announces the number of search results (site, plugin and theme search). */
function rrzeMsmSpeakSearchResultCount(count, noResultsMessage) {
    var config = getAdminConfig();

    if (!config) {
        return;
    }

    if (count === 0) {
        rrzeMsmSpeak(noResultsMessage);
    } else if (count === 1) {
        rrzeMsmSpeak(config.searchResultOne);
    } else {
        rrzeMsmSpeak(String(config.searchResultMany || '').replace('%s', String(count)));
    }
}

/** Announces the number of matching rows once typing in a table filter pauses. */
function rrzeMsmAnnounceSiteTableFilter(wrapper) {
    if (rrzeMsmTableFilterAnnounceTimer) {
        window.clearTimeout(rrzeMsmTableFilterAnnounceTimer);
    }

    rrzeMsmTableFilterAnnounceWrapper = wrapper;
    rrzeMsmTableFilterAnnounceTimer = window.setTimeout(rrzeMsmSpeakSiteTableFilterCount, 700);
}

function rrzeMsmSpeakSiteTableFilterCount() {
    var config = getAdminConfig();
    var wrapper = rrzeMsmTableFilterAnnounceWrapper;
    var count = 0;

    rrzeMsmTableFilterAnnounceTimer = 0;

    if (!config || !wrapper) {
        return;
    }

    count = parseInt(String(wrapper.getAttribute('data-filtered-count') || '0'), 10);

    if (count === 0) {
        rrzeMsmSpeak(config.tableFilterNone);
    } else if (count === 1) {
        rrzeMsmSpeak(config.tableFilterOne);
    } else {
        rrzeMsmSpeak(String(config.tableFilterMany || '').replace('%s', String(count)));
    }
}

function getAdminConfig() {
    if (typeof window.rrzeMultisiteManagerAdmin === 'undefined') {
        return null;
    }

    return window.rrzeMultisiteManagerAdmin;
}

function getAdminI18nString(key, fallback) {
    var config = getAdminConfig();

    if (config && typeof config[key] === 'string' && config[key] !== '') {
        return config[key];
    }

    return fallback;
}

function submitViewForm() {
    var form = document.querySelector('.rrze-msm-view-form');

    if (form) {
        form.submit();
    }
}

/**
 * Settings row list "folder in the uploads directory → plugin": "Add folder"
 * appends a row from the <template>, "Remove" deletes a row.
 */
function initPluginFolderMap() {
    var buttons = document.querySelectorAll('.rrze-msm-plugin-folder-map-add');
    var index = 0;

    if (!buttons.length) {
        return;
    }

    for (index = 0; index < buttons.length; index++) {
        buttons[index].addEventListener('click', onPluginFolderMapAdd);
    }

    document.addEventListener('click', onPluginFolderMapRemove);
}

function onPluginFolderMapAdd(event) {
    var button = event.currentTarget;
    var wrap = button.closest('.rrze-msm-plugin-folder-map-wrap');
    var template = wrap ? wrap.querySelector('template.rrze-msm-plugin-folder-map-template') : null;
    var body = wrap ? wrap.querySelector('tbody') : null;
    var nextIndex = parseInt(button.getAttribute('data-next-index') || '0', 10) || 0;
    var newInput = null;

    if (!template || !body) {
        return;
    }

    body.insertAdjacentHTML('beforeend', template.innerHTML.split('__INDEX__').join(String(nextIndex)));
    button.setAttribute('data-next-index', String(nextIndex + 1));
    newInput = body.lastElementChild ? body.lastElementChild.querySelector('input[type="text"]') : null;

    if (newInput) {
        newInput.focus();
    }
}

function onPluginFolderMapRemove(event) {
    var button = event.target && event.target.closest ? event.target.closest('.rrze-msm-plugin-folder-map-remove') : null;
    var row = button ? button.closest('tr') : null;
    var wrap = button ? button.closest('.rrze-msm-plugin-folder-map-wrap') : null;
    var addButton = wrap ? wrap.querySelector('.rrze-msm-plugin-folder-map-add') : null;

    if (!row) {
        return;
    }

    event.preventDefault();
    row.parentNode.removeChild(row);

    if (addButton) {
        addButton.focus();
    }
}

function initViewSelect() {
    var select = document.querySelector('#rrze-msm-view-select');

    if (!select) {
        return;
    }

    select.addEventListener('change', submitViewForm);
}

function initVisibleSiteSelection() {
    var toggles = document.querySelectorAll('.rrze-msm-select-visible-sites');
    var i = 0;

    for (i = 0; i < toggles.length; i++) {
        toggles[i].addEventListener('change', function (event) {
            var table = event.currentTarget.closest('table');
            var checkboxes = table ? table.querySelectorAll('input[name="site_ids[]"]') : [];
            var index = 0;

            for (index = 0; index < checkboxes.length; index++) {
                checkboxes[index].checked = event.currentTarget.checked;
            }
        });
    }
}

function initNetworkUsersPerPageSelection() {
    var select = document.querySelector('select.rrze-msm-network-users-per-page');
    var applyButton = document.querySelector('.rrze-msm-network-users-per-page-apply');

    if (!select || !applyButton) {
        return;
    }

    applyButton.addEventListener('click', function () {
        var url = new window.URL(window.location.href);

        url.searchParams.set(select.name, select.value);
        url.searchParams.delete('paged');
        window.location.assign(url.toString());
    });
}

function closeDeleteCptModal() {
    rrzeMsmCloseModal(document.querySelector('#rrze-msm-delete-cpt-modal'));
}

function updateDeleteCptSubmitState() {
    var checkbox = document.querySelector('#rrze-msm-delete-cpt-confirm');
    var submit = document.querySelector('#rrze-msm-delete-cpt-submit');

    if (!checkbox || !submit) {
        return;
    }

    submit.disabled = !checkbox.checked;
}

function closePluginDeactivateModal() {
    rrzeMsmCloseModal(document.querySelector('#rrze-msm-plugin-deactivate-modal'));
}

function updatePluginDeactivateSubmitState() {
    var checkbox = document.querySelector('#rrze-msm-plugin-deactivate-confirm');
    var submit = document.querySelector('#rrze-msm-plugin-deactivate-submit');

    if (!checkbox || !submit) {
        return;
    }

    if (checkbox.checked) {
        submit.classList.remove('disabled');
        submit.removeAttribute('aria-disabled');
        return;
    }

    submit.classList.add('disabled');
    submit.setAttribute('aria-disabled', 'true');
}

function closeSiteDeleteModal() {
    rrzeMsmCloseModal(document.querySelector('#rrze-msm-site-delete-modal'));
}

function updateSiteDeleteSubmitState() {
    var checkbox = document.querySelector('#rrze-msm-site-delete-confirm');
    var submit = document.querySelector('#rrze-msm-site-delete-submit');

    if (!checkbox || !submit) {
        return;
    }

    if (checkbox.checked) {
        submit.classList.remove('disabled');
        submit.removeAttribute('aria-disabled');
        return;
    }

    submit.classList.add('disabled');
    submit.setAttribute('aria-disabled', 'true');
}

/*
 * Shared behaviour of the confirmation dialogs (.rrze-msm-modal): focus moves
 * into the dialog, Tab stays inside it, Escape closes it and the focus
 * returns to the control that opened it. Each dialog passes its own close
 * function, so Escape does what its Cancel button does.
 */
var rrzeMsmModalState = {
    modal: null,
    opener: null,
    onClose: null
};

function getOrphanFileDeleteModal() {
    return document.querySelector('#rrze-msm-orphan-file-delete-modal');
}

function rrzeMsmGetModalFocusables(modal) {
    var candidates = modal.querySelectorAll('button, [href], input:not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])');
    var focusables = [];
    var i = 0;

    for (i = 0; i < candidates.length; i++) {
        if (!candidates[i].disabled && candidates[i].offsetParent !== null) {
            focusables.push(candidates[i]);
        }
    }

    return focusables;
}

function rrzeMsmOpenModal(modal, opener, initialFocus, onClose) {
    if (!modal) {
        return;
    }

    rrzeMsmModalState.modal = modal;
    rrzeMsmModalState.opener = opener || document.activeElement;
    rrzeMsmModalState.onClose = onClose || null;
    modal.removeAttribute('hidden');
    document.addEventListener('keydown', onRrzeMsmModalKeydown);

    if (initialFocus && typeof initialFocus.focus === 'function') {
        initialFocus.focus();
    }
}

function rrzeMsmCloseModal(modal) {
    var opener = null;

    if (!modal) {
        return;
    }

    modal.setAttribute('hidden', 'hidden');

    if (rrzeMsmModalState.modal !== modal) {
        return;
    }

    opener = rrzeMsmModalState.opener;
    document.removeEventListener('keydown', onRrzeMsmModalKeydown);
    rrzeMsmModalState.modal = null;
    rrzeMsmModalState.opener = null;
    rrzeMsmModalState.onClose = null;

    // Return the focus to the control that opened the dialog.
    if (opener && typeof opener.focus === 'function' && document.body.contains(opener)) {
        opener.focus();
    }
}

function onRrzeMsmModalKeydown(event) {
    var modal = rrzeMsmModalState.modal;
    var focusables = [];
    var first = null;
    var last = null;

    if (!modal || modal.hasAttribute('hidden')) {
        return;
    }

    if (event.key === 'Escape') {
        event.preventDefault();

        if (rrzeMsmModalState.onClose) {
            rrzeMsmModalState.onClose();
        } else {
            rrzeMsmCloseModal(modal);
        }

        return;
    }

    if (event.key !== 'Tab') {
        return;
    }

    // Keep the focus inside the dialog, also if it had left it (e.g. by a click on the backdrop).
    focusables = rrzeMsmGetModalFocusables(modal);

    if (!focusables.length) {
        event.preventDefault();
        return;
    }

    first = focusables[0];
    last = focusables[focusables.length - 1];

    if (!modal.contains(document.activeElement)) {
        event.preventDefault();
        (event.shiftKey ? last : first).focus();
    } else if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

function closeOrphanFileDeleteModal() {
    var modal = getOrphanFileDeleteModal();

    if (!modal) {
        return;
    }

    // A running bulk deletion is not interrupted mid-step: closing cancels it.
    if (rrzeMsmBulkDelete.running) {
        rrzeMsmCancelBulkDelete();
        return;
    }

    if (rrzeMsmBulkDelete.finished && rrzeMsmBulkDelete.deleted > 0) {
        window.location.reload();
        return;
    }

    rrzeMsmCloseModal(modal);
}

function formatStorageBytes(bytes) {
    var units = ['B', 'KB', 'MB', 'GB', 'TB'];
    var value = Math.max(0, Number(bytes) || 0);
    var unitIndex = 0;
    var locale = document.documentElement.lang || undefined;

    while (value >= 1024 && unitIndex < units.length - 1) {
        value = value / 1024;
        unitIndex++;
    }

    return value.toLocaleString(locale, { maximumFractionDigits: unitIndex === 0 ? 0 : 1 }) + ' ' + units[unitIndex];
}

function getOrphanFileDeleteModalText(modal, name) {
    return modal.getAttribute('data-' + name) || '';
}

/**
 * Words the dialog for what will really happen: files without a media
 * library entry are always deleted permanently; media library entries go to
 * the trash only if MEDIA_TRASH is enabled (data-media-trash).
 */
function openOrphanFileDeleteModal(opener, kind, count, totalBytes, targetText) {
    var modal = getOrphanFileDeleteModal();
    var title = document.querySelector('#rrze-msm-orphan-file-delete-title');
    var message = document.querySelector('#rrze-msm-orphan-file-delete-message');
    var summary = document.querySelector('#rrze-msm-orphan-file-delete-summary');
    var target = document.querySelector('#rrze-msm-orphan-file-delete-target');
    var confirmLabel = document.querySelector('#rrze-msm-orphan-file-delete-confirm-label');
    var submit = document.querySelector('#rrze-msm-orphan-file-delete-submit');
    var checkbox = document.querySelector('#rrze-msm-orphan-file-delete-confirm');
    var toTrash = false;
    var countText = '';

    if (!modal || !title || !message || !summary || !target || !confirmLabel || !submit || !checkbox) {
        return;
    }

    toTrash = kind === 'attachment' && modal.getAttribute('data-media-trash') === '1';
    title.textContent = getOrphanFileDeleteModalText(modal, kind === 'attachment' ? (toTrash ? 'title-attachment-trash' : 'title-attachment') : 'title-file');
    message.textContent = getOrphanFileDeleteModalText(modal, kind === 'attachment' ? (toTrash ? 'message-attachment-trash' : 'message-attachment') : 'message-file');
    confirmLabel.textContent = getOrphanFileDeleteModalText(modal, toTrash ? 'confirm-trash' : 'confirm-permanent');
    submit.textContent = getOrphanFileDeleteModalText(modal, toTrash ? 'submit-trash' : 'submit-permanent');
    countText = count === 1
        ? getOrphanFileDeleteModalText(modal, 'count-one')
        : getOrphanFileDeleteModalText(modal, 'count-many').replace('%s', String(count));
    summary.textContent = getOrphanFileDeleteModalText(modal, 'summary')
        .replace('%1$s', countText)
        .replace('%2$s', formatStorageBytes(totalBytes));
    target.textContent = targetText;
    checkbox.checked = false;
    updateOrphanFileDeleteSubmitState();
    rrzeMsmOpenModal(modal, opener, checkbox, closeOrphanFileDeleteModal);
}
function updateOrphanFileDeleteSubmitState() {
    var checkbox = document.querySelector('#rrze-msm-orphan-file-delete-confirm');
    var submit = document.querySelector('#rrze-msm-orphan-file-delete-submit');

    if (!checkbox || !submit) {
        return;
    }

    submit.disabled = !checkbox.checked;
}

function onDeleteCptButtonClick(event) {
    var button = event.currentTarget;
    var modal = document.querySelector('#rrze-msm-delete-cpt-modal');
    var target = document.querySelector('#rrze-msm-delete-cpt-target');
    var input = document.querySelector('#rrze-msm-delete-cpt-input');
    var checkbox = document.querySelector('#rrze-msm-delete-cpt-confirm');

    if (!button || !modal || !target || !input || !checkbox) {
        return;
    }

    target.textContent = button.getAttribute('data-post-type-label') || button.getAttribute('data-post-type') || '';
    input.value = button.getAttribute('data-post-type') || '';
    checkbox.checked = false;
    updateDeleteCptSubmitState();
    rrzeMsmOpenModal(modal, button, checkbox, closeDeleteCptModal);
}

function onPluginDeactivateButtonClick(event) {
    var button = event.currentTarget;
    var modal = document.querySelector('#rrze-msm-plugin-deactivate-modal');
    var target = document.querySelector('#rrze-msm-plugin-deactivate-target');
    var submit = document.querySelector('#rrze-msm-plugin-deactivate-submit');
    var checkbox = document.querySelector('#rrze-msm-plugin-deactivate-confirm');

    if (!button || !modal || !target || !submit || !checkbox) {
        return;
    }

    target.textContent = button.getAttribute('data-plugin-name') || '';
    submit.setAttribute('href', button.getAttribute('data-deactivate-url') || '#');
    checkbox.checked = false;
    updatePluginDeactivateSubmitState();
    rrzeMsmOpenModal(modal, button, checkbox, closePluginDeactivateModal);
}

function onSiteDeleteButtonClick(event) {
    var button = event.currentTarget;
    var modal = document.querySelector('#rrze-msm-site-delete-modal');
    var target = document.querySelector('#rrze-msm-site-delete-target');
    var submit = document.querySelector('#rrze-msm-site-delete-submit');
    var checkbox = document.querySelector('#rrze-msm-site-delete-confirm');

    event.preventDefault();

    if (!button || !modal || !target || !submit || !checkbox) {
        return;
    }

    target.textContent = button.getAttribute('data-site-name') || '';
    submit.setAttribute('href', button.getAttribute('data-delete-url') || '#');
    checkbox.checked = false;
    updateSiteDeleteSubmitState();
    rrzeMsmOpenModal(modal, button, checkbox, closeSiteDeleteModal);
}

function onOrphanFileDeleteButtonClick(event) {
    var button = event.currentTarget;
    var modal = document.querySelector('#rrze-msm-orphan-file-delete-modal');
    var target = document.querySelector('#rrze-msm-orphan-file-delete-target');
    var pathInput = document.querySelector('#rrze-msm-orphan-file-delete-path');
    var pathsContainer = document.querySelector('#rrze-msm-orphan-file-delete-paths');
    var siteInput = document.querySelector('#rrze-msm-orphan-file-delete-site-id');
    var nonceInput = document.querySelector('#rrze-msm-orphan-file-delete-nonce');
    var checkbox = document.querySelector('#rrze-msm-orphan-file-delete-confirm');

    event.preventDefault();

    if (!button || !modal || !target || !pathInput || !pathsContainer || !siteInput || !nonceInput || !checkbox) {
        return;
    }

    pathInput.value = button.getAttribute('data-file-path') || '';
    pathsContainer.innerHTML = '';
    siteInput.value = button.getAttribute('data-site-id') || '';
    nonceInput.value = button.getAttribute('data-delete-nonce') || '';
    rrzeMsmLeaveBulkDelete(modal);
    openOrphanFileDeleteModal(button, 'file', 1, button.getAttribute('data-size-bytes') || 0, button.getAttribute('data-file-path') || '');
}

function onOrphanFileBulkDeleteButtonClick(event) {
    var button = event.currentTarget;
    var modal = document.querySelector('#rrze-msm-orphan-file-delete-modal');
    var target = document.querySelector('#rrze-msm-orphan-file-delete-target');
    var pathInput = document.querySelector('#rrze-msm-orphan-file-delete-path');
    var pathsContainer = document.querySelector('#rrze-msm-orphan-file-delete-paths');
    var siteInput = document.querySelector('#rrze-msm-orphan-file-delete-site-id');
    var nonceInput = document.querySelector('#rrze-msm-orphan-file-delete-nonce');
    var checkbox = document.querySelector('#rrze-msm-orphan-file-delete-confirm');
    var checkboxes = [];
    var candidates = [];
    var i = 0;
    var hiddenInput = null;
    var selectionName = '';
    var bulkActionSelector = '';
    var bulkAction = null;
    var totalBytes = 0;

    if (!button || !modal || !target || !pathInput || !pathsContainer || !siteInput || !nonceInput || !checkbox) {
        return;
    }

    bulkActionSelector = button.getAttribute('data-bulk-action-selector') || '';

    if (bulkActionSelector !== '') {
        bulkAction = document.querySelector(bulkActionSelector);

        if (!bulkAction || bulkAction.value !== 'delete') {
            return;
        }
    }

    selectionName = button.getAttribute('data-selection-name') || 'relative_paths[]';
    candidates = document.getElementsByName(selectionName);

    for (i = 0; i < candidates.length; i++) {
        if (candidates[i].checked) {
            checkboxes.push(candidates[i]);
        }
    }

    if (!checkboxes.length) {
        window.alert(getAdminI18nString('selectFileFirst', 'Please select at least one file first.'));
        return;
    }

    pathInput.value = '';
    pathsContainer.innerHTML = '';

    for (i = 0; i < checkboxes.length; i++) {
        hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = checkboxes[i].name || 'relative_paths[]';
        hiddenInput.value = checkboxes[i].value || '';
        pathsContainer.appendChild(hiddenInput);
        totalBytes += Number(checkboxes[i].getAttribute('data-size-bytes') || 0);
    }

    siteInput.value = button.getAttribute('data-site-id') || '';
    nonceInput.value = button.getAttribute('data-delete-nonce') || '';
    rrzeMsmPrepareBulkDelete(modal, button, checkboxes, selectionName === 'attachment_ids[]' ? 'attachment' : 'file');
    openOrphanFileDeleteModal(
        button,
        selectionName === 'attachment_ids[]' ? 'attachment' : 'file',
        checkboxes.length,
        totalBytes,
        checkboxes.length === 1 ? (checkboxes[0].getAttribute('data-file-path') || checkboxes[0].value || '') : ''
    );
}

function onUnusedAttachmentDeleteButtonClick(event) {
    var button = event.currentTarget;
    var modal = document.querySelector('#rrze-msm-orphan-file-delete-modal');
    var target = document.querySelector('#rrze-msm-orphan-file-delete-target');
    var pathInput = document.querySelector('#rrze-msm-orphan-file-delete-path');
    var pathsContainer = document.querySelector('#rrze-msm-orphan-file-delete-paths');
    var siteInput = document.querySelector('#rrze-msm-orphan-file-delete-site-id');
    var nonceInput = document.querySelector('#rrze-msm-orphan-file-delete-nonce');
    var checkbox = document.querySelector('#rrze-msm-orphan-file-delete-confirm');
    var hiddenInput = null;

    if (!button || !modal || !target || !pathInput || !pathsContainer || !siteInput || !nonceInput || !checkbox) {
        return;
    }

    pathInput.value = '';
    pathsContainer.innerHTML = '';
    hiddenInput = document.createElement('input');
    hiddenInput.type = 'hidden';
    hiddenInput.name = 'attachment_ids[]';
    hiddenInput.value = button.getAttribute('data-attachment-id') || '';
    pathsContainer.appendChild(hiddenInput);
    siteInput.value = button.getAttribute('data-site-id') || '';
    nonceInput.value = button.getAttribute('data-delete-nonce') || '';
    rrzeMsmLeaveBulkDelete(modal);
    openOrphanFileDeleteModal(button, 'attachment', 1, button.getAttribute('data-size-bytes') || 0, button.getAttribute('data-file-path') || '');
}

function onUnusedAttachmentDeleteDelegatedClick(event) {
    var button = event.target.closest('.rrze-msm-open-unused-attachment-delete-modal');

    if (!button) {
        return;
    }

    event.preventDefault();
    onUnusedAttachmentDeleteButtonClick({ currentTarget: button });
}

function onCloseDeleteCptModalClick(event) {
    event.preventDefault();
    closeDeleteCptModal();
}

function onClosePluginDeactivateModalClick(event) {
    event.preventDefault();
    closePluginDeactivateModal();
}

function onPluginDeactivateSubmitClick(event) {
    var submit = event.currentTarget;

    if (!submit || submit.getAttribute('aria-disabled') === 'true') {
        event.preventDefault();
    }
}

function onCloseSiteDeleteModalClick(event) {
    event.preventDefault();
    closeSiteDeleteModal();
}

function onCloseOrphanFileDeleteModalClick(event) {
    event.preventDefault();
    closeOrphanFileDeleteModal();
}

function onSiteDeleteSubmitClick(event) {
    var submit = event.currentTarget;

    if (!submit || submit.getAttribute('aria-disabled') === 'true') {
        event.preventDefault();
    }
}

function onOrphanFileDeleteSubmitClick(event) {
    var submit = event.currentTarget;

    if (!submit || submit.disabled) {
        event.preventDefault();
    }
}

function initDeleteCptModal() {
    var openButtons = document.querySelectorAll('.rrze-msm-open-delete-cpt-modal');
    var closeButtons = document.querySelectorAll('.rrze-msm-close-modal');
    var checkbox = document.querySelector('#rrze-msm-delete-cpt-confirm');
    var i = 0;

    for (i = 0; i < openButtons.length; i++) {
        openButtons[i].addEventListener('click', onDeleteCptButtonClick);
    }

    for (i = 0; i < closeButtons.length; i++) {
        closeButtons[i].addEventListener('click', onCloseDeleteCptModalClick);
    }

    if (checkbox) {
        checkbox.addEventListener('change', updateDeleteCptSubmitState);
    }
}

function initPluginDeactivateModal() {
    var openButtons = document.querySelectorAll('.rrze-msm-open-plugin-deactivate-modal');
    var closeButtons = document.querySelectorAll('.rrze-msm-close-plugin-modal');
    var checkbox = document.querySelector('#rrze-msm-plugin-deactivate-confirm');
    var submit = document.querySelector('#rrze-msm-plugin-deactivate-submit');
    var i = 0;

    for (i = 0; i < openButtons.length; i++) {
        openButtons[i].addEventListener('click', onPluginDeactivateButtonClick);
    }

    for (i = 0; i < closeButtons.length; i++) {
        closeButtons[i].addEventListener('click', onClosePluginDeactivateModalClick);
    }

    if (checkbox) {
        checkbox.addEventListener('change', updatePluginDeactivateSubmitState);
    }

    if (submit) {
        submit.addEventListener('click', onPluginDeactivateSubmitClick);
        updatePluginDeactivateSubmitState();
    }
}

function initSiteDeleteModal() {
    var openButtons = document.querySelectorAll('.rrze-msm-open-site-delete-modal');
    var closeButtons = document.querySelectorAll('.rrze-msm-close-site-delete-modal');
    var checkbox = document.querySelector('#rrze-msm-site-delete-confirm');
    var submit = document.querySelector('#rrze-msm-site-delete-submit');
    var i = 0;

    for (i = 0; i < openButtons.length; i++) {
        openButtons[i].addEventListener('click', onSiteDeleteButtonClick);
    }

    for (i = 0; i < closeButtons.length; i++) {
        closeButtons[i].addEventListener('click', onCloseSiteDeleteModalClick);
    }

    if (checkbox) {
        checkbox.addEventListener('change', updateSiteDeleteSubmitState);
    }

    if (submit) {
        submit.addEventListener('click', onSiteDeleteSubmitClick);
        updateSiteDeleteSubmitState();
    }
}

function initOrphanFileDeleteModal() {
    var openButtons = document.querySelectorAll('.rrze-msm-open-orphan-file-delete-modal');
    var openBulkButtons = document.querySelectorAll('.rrze-msm-open-orphan-file-bulk-delete-modal');
    var closeButtons = document.querySelectorAll('.rrze-msm-close-orphan-file-delete-modal');
    var checkbox = document.querySelector('#rrze-msm-orphan-file-delete-confirm');
    var submit = document.querySelector('#rrze-msm-orphan-file-delete-submit');
    var i = 0;

    for (i = 0; i < openButtons.length; i++) {
        openButtons[i].addEventListener('click', onOrphanFileDeleteButtonClick);
    }

    for (i = 0; i < openBulkButtons.length; i++) {
        openBulkButtons[i].addEventListener('click', onOrphanFileBulkDeleteButtonClick);
    }

    document.addEventListener('click', onUnusedAttachmentDeleteDelegatedClick);

    for (i = 0; i < closeButtons.length; i++) {
        closeButtons[i].addEventListener('click', onCloseOrphanFileDeleteModalClick);
    }

    if (checkbox) {
        checkbox.addEventListener('change', updateOrphanFileDeleteSubmitState);
    }

    if (submit) {
        submit.addEventListener('click', onOrphanFileDeleteSubmitClick);
        updateOrphanFileDeleteSubmitState();
    }

    rrzeMsmInitBulkDelete();
}

function moveWidget(widget, direction) {
    var sibling = null;
    var parent = null;

    if (!widget || !widget.parentNode) {
        return;
    }

    parent = widget.parentNode;

    if (direction === 'up') {
        sibling = widget.previousElementSibling;

        if (sibling) {
            parent.insertBefore(widget, sibling);
        }
        return;
    }

    sibling = widget.nextElementSibling;

    if (sibling) {
        parent.insertBefore(sibling, widget);
    }
}

function updateWidgetMoveButtons(grid) {
    var widgets = [];
    var i = 0;
    var widget = null;
    var moveUp = null;
    var moveDown = null;

    if (!grid) {
        return;
    }

    widgets = grid.querySelectorAll('.rrze-msm-widget[data-widget-id]');

    for (i = 0; i < widgets.length; i++) {
        widget = widgets[i];
        moveUp = widget.querySelector('.rrze-msm-widget-move-up');
        moveDown = widget.querySelector('.rrze-msm-widget-move-down');

        if (moveUp) {
            moveUp.disabled = (i === 0);
            moveUp.setAttribute('aria-disabled', i === 0 ? 'true' : 'false');
        }

        if (moveDown) {
            moveDown.disabled = (i === widgets.length - 1);
            moveDown.setAttribute('aria-disabled', i === widgets.length - 1 ? 'true' : 'false');
        }
    }
}

function onWidgetMoveClick(event) {
    var button = event.currentTarget;
    var widget = button.closest('.rrze-msm-widget[data-widget-id]');
    var grid = document.querySelector('.rrze-msm-grid-primary');
    var direction = button.getAttribute('data-direction') || '';
    var otherButton = null;
    var widgets = [];
    var heading = null;

    if (!widget || !grid) {
        return;
    }

    moveWidget(widget, direction);
    updateWidgetMoveButtons(grid);
    saveWidgetOrder(grid);

    // Keyboard use: moving the widget in the DOM may drop the focus. Keep it
    // on the button, or on the other move button once the widget reached
    // the first or last place, and announce the new position.
    otherButton = widget.querySelector(direction === 'up' ? '.rrze-msm-widget-move-down' : '.rrze-msm-widget-move-up');
    if (!button.disabled) {
        button.focus();
    } else if (otherButton && !otherButton.disabled) {
        otherButton.focus();
    }

    widgets = Array.prototype.slice.call(grid.querySelectorAll('.rrze-msm-widget[data-widget-id]'));
    heading = widget.querySelector('h2');
    rrzeMsmSpeak(replaceNumberedPlaceholders(
        getAdminI18nString('widgetMovedTo', '%1$s: position %2$s of %3$s.'),
        [heading ? heading.textContent.trim() : '', String(widgets.indexOf(widget) + 1), String(widgets.length)]
    ));
}

// Info button of a widget: shows or hides the info panel below the title
// (description and explanations, Widgets::renderInfoPanel()).
function setWidgetInfoOpen(button, open) {
    var panel = document.getElementById(button.getAttribute('aria-controls') || '');

    if (!panel) {
        return;
    }

    panel.hidden = !open;
    button.setAttribute('aria-expanded', open ? 'true' : 'false');
}

function onWidgetInfoClick(event) {
    var button = event.currentTarget;

    setWidgetInfoOpen(button, button.getAttribute('aria-expanded') !== 'true');
}

// Escape closes the open info panel of the widget that has the focus and
// returns the focus to its info button.
function onWidgetInfoKeydown(event) {
    var widget = null;
    var button = null;

    if (event.key !== 'Escape' || !event.target || !event.target.closest) {
        return;
    }

    widget = event.target.closest('.rrze-msm-widget');
    button = widget ? widget.querySelector('.rrze-msm-widget-info-toggle[aria-expanded="true"]') : null;

    if (!button) {
        return;
    }

    setWidgetInfoOpen(button, false);
    button.focus();
}

function initWidgetControls() {
    var buttons = document.querySelectorAll('.rrze-msm-widget-move');
    var widthButtons = document.querySelectorAll('.rrze-msm-widget-width');
    var infoButtons = document.querySelectorAll('.rrze-msm-widget-info-toggle');
    var i = 0;

    for (i = 0; i < buttons.length; i++) {
        buttons[i].addEventListener('click', onWidgetMoveClick);
    }

    for (i = 0; i < widthButtons.length; i++) {
        widthButtons[i].addEventListener('click', onWidgetWidthClick);
    }

    for (i = 0; i < infoButtons.length; i++) {
        infoButtons[i].addEventListener('click', onWidgetInfoClick);
    }

    if (infoButtons.length > 0) {
        document.addEventListener('keydown', onWidgetInfoKeydown);
    }
}

function getWidgetWidthCookieName(view) {
    return 'rrze_msm_widget_widths_' + view;
}

// Personal widget width per view: stored as cookie (widget id => width key),
// read by the dashboard on the next page load. Picking the width the view
// sets removes the personal choice again.
function onWidgetWidthClick(event) {
    var button = event.currentTarget;
    var widget = button.closest('.rrze-msm-widget[data-widget-id]');
    var group = button.closest('.rrze-msm-widget-widths');
    var grid = document.querySelector('.rrze-msm-grid-primary');
    var config = getAdminConfig();
    var widgetId = widget ? (widget.getAttribute('data-widget-id') || '') : '';
    var width = button.getAttribute('data-width') || '';
    var viewWidth = group ? (group.getAttribute('data-view-width') || '') : '';
    var view = (grid && grid.getAttribute('data-current-view')) || (config && config.currentView) || 'default';
    var cookieName = getWidgetWidthCookieName(view);
    var widths = {};
    var cookieValue = '';

    if (widgetId === '' || width === '' || button.getAttribute('aria-pressed') === 'true') {
        return;
    }

    cookieValue = getCookie(cookieName);

    if (cookieValue !== '') {
        try {
            widths = JSON.parse(cookieValue) || {};
        } catch (error) {
            widths = {};
        }
    }

    if (typeof widths !== 'object' || Array.isArray(widths)) {
        widths = {};
    }

    if (width === viewWidth) {
        delete widths[widgetId];
    } else {
        widths[widgetId] = width;
    }

    setCookie(cookieName, JSON.stringify(widths), 365);
    window.location.reload();
}

function getWidgetOrder(grid) {
    var widgets = grid.querySelectorAll('.rrze-msm-widget[data-widget-id]');
    var order = [];
    var i = 0;
    var widgetId = '';

    for (i = 0; i < widgets.length; i++) {
        widgetId = widgets[i].getAttribute('data-widget-id') || '';

        if (widgetId !== '') {
            order.push(widgetId);
        }
    }

    return order;
}

function getCookieName(view) {
    return 'rrze_msm_widget_order_' + view;
}

function getColorModeCookieName() {
    return 'rrze_msm_color_mode';
}

function setCookie(name, value, days) {
    var expires = '';
    var date = new Date();

    date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
    expires = '; expires=' + date.toUTCString();
    // Secure under HTTPS, so the preference cookies are never sent unencrypted.
    document.cookie = name + '=' + encodeURIComponent(value) + expires + '; path=/; SameSite=Lax' + (window.location.protocol === 'https:' ? '; Secure' : '');
}

function getCookie(name) {
    var cookies = document.cookie ? document.cookie.split(';') : [];
    var i = 0;
    var cookie = '';
    var parts = [];
    var cookieName = '';

    for (i = 0; i < cookies.length; i++) {
        cookie = cookies[i].trim();
        parts = cookie.split('=');
        cookieName = parts.shift();

        if (cookieName === name) {
            return decodeURIComponent(parts.join('='));
        }
    }

    return '';
}

function saveWidgetOrder(grid) {
    var config = getAdminConfig();
    var view = '';
    var order = [];

    if (!config || !grid) {
        return;
    }

    view = grid.getAttribute('data-current-view') || config.currentView || 'default';
    order = getWidgetOrder(grid);
    setCookie(getCookieName(view), JSON.stringify(order), 365);
}

function applySavedWidgetOrder(grid) {
    var config = getAdminConfig();
    var view = '';
    var cookieValue = '';
    var order = [];
    var i = 0;
    var widgetId = '';
    var widget = null;

    if (!config || !grid) {
        return;
    }

    view = grid.getAttribute('data-current-view') || config.currentView || 'default';
    cookieValue = getCookie(getCookieName(view));

    if (cookieValue === '') {
        return;
    }

    try {
        order = JSON.parse(cookieValue);
    } catch (error) {
        return;
    }

    if (!Array.isArray(order)) {
        return;
    }

    for (i = 0; i < order.length; i++) {
        widgetId = String(order[i] || '');
        widget = grid.querySelector('.rrze-msm-widget[data-widget-id="' + widgetId + '"]');

        if (widget) {
            grid.appendChild(widget);
        }
    }
}

function initSortableWidgets() {
    var grid = document.querySelector('.rrze-msm-grid-primary');

    if (!grid) {
        return;
    }

    applySavedWidgetOrder(grid);
    updateWidgetMoveButtons(grid);
}

function getOwnedSiteTableElement(wrapper) {
    var tables = wrapper.querySelectorAll('table.rrze-msm-table');
    var i = 0;

    for (i = 0; i < tables.length; i++) {
        if (tables[i].closest('.rrze-msm-site-table-wrap') === wrapper) {
            return tables[i];
        }
    }

    return null;
}

function getOwnedSiteTableElementBySelector(wrapper, selector) {
    var elements = wrapper.querySelectorAll(selector);
    var i = 0;

    for (i = 0; i < elements.length; i++) {
        if (elements[i].closest('.rrze-msm-site-table-wrap') === wrapper) {
            return elements[i];
        }
    }

    return null;
}

function getSiteTableRows(wrapper) {
    var table = getOwnedSiteTableElement(wrapper);

    if (!table || !table.tBodies.length) {
        return [];
    }

    return Array.prototype.slice.call(table.tBodies[0].rows);
}

function getSiteTableSearchQuery(wrapper) {
    var input = getOwnedSiteTableElementBySelector(wrapper, '.rrze-msm-site-table-search');

    if (!input) {
        return '';
    }

    return String(input.value || '').trim().toLowerCase();
}

function getSiteTableStatusFilter(wrapper) {
    var select = getOwnedSiteTableElementBySelector(wrapper, '.rrze-msm-site-table-status-filter');
    var value = '';

    if (!select) {
        return 'all';
    }

    value = String(select.value || 'all');

    return value === 'active' || value === 'inactive' ? value : 'all';
}

/**
 * Folder filter (first level of the upload path), applied with the "Filter"
 * button as in WordPress list tables. An empty value shows all folders.
 */
function getSiteTableFolderFilter(wrapper) {
    return wrapper.hasAttribute('data-folder-filter') ? String(wrapper.getAttribute('data-folder-filter')) : null;
}

/** Upload author filter of the storage analysis file tables (data-author), applied with the same button. */
function getSiteTableAuthorFilter(wrapper) {
    return wrapper.hasAttribute('data-author-filter') ? String(wrapper.getAttribute('data-author-filter')) : null;
}

function filterSiteTableRows(wrapper, rows) {
    var query = getSiteTableSearchQuery(wrapper);
    var statusFilter = getSiteTableStatusFilter(wrapper);
    var folderFilter = getSiteTableFolderFilter(wrapper);
    var authorFilter = getSiteTableAuthorFilter(wrapper);
    var filteredRows = [];
    var i = 0;
    var sortName = '';

    for (i = 0; i < rows.length; i++) {
        sortName = String(getSiteTableSortValue(rows[i], 'name') || '').toLowerCase();

        if (query !== '' && sortName.indexOf(query) === -1) {
            continue;
        }

        if (statusFilter !== 'all' && rows[i].getAttribute('data-site-status') !== statusFilter) {
            continue;
        }

        if (folderFilter !== null && (rows[i].getAttribute('data-folder') || '') !== folderFilter) {
            continue;
        }

        if (authorFilter !== null && (rows[i].getAttribute('data-author') || '') !== authorFilter) {
            continue;
        }

        filteredRows.push(rows[i]);
    }

    return filteredRows;
}

function getSiteTablePerPage(wrapper) {
    var select = getOwnedSiteTableElementBySelector(wrapper, '.rrze-msm-site-table-per-page');
    var perPage = 0;

    if (!select) {
        perPage = parseInt(wrapper.getAttribute('data-default-per-page') || '10', 10);

        return isNaN(perPage) || perPage < 1 ? 10 : perPage;
    }

    perPage = parseInt(select.value, 10);

    if (isNaN(perPage) || perPage < 1) {
        perPage = parseInt(wrapper.getAttribute('data-default-per-page') || '10', 10);
    }

    if (isNaN(perPage) || perPage < 1) {
        return 10;
    }

    return perPage;
}

function getSiteTableCurrentPage(wrapper) {
    var currentPage = parseInt(wrapper.getAttribute('data-current-page') || '1', 10);

    if (isNaN(currentPage) || currentPage < 1) {
        return 1;
    }

    return currentPage;
}

function getSiteTableSortKey(wrapper) {
    return wrapper.getAttribute('data-sort-key') || 'name';
}

function getSiteTableSortDirection(wrapper) {
    var direction = wrapper.getAttribute('data-sort-direction') || 'asc';

    if (direction !== 'desc') {
        return 'asc';
    }

    return 'desc';
}

function getSiteTableSortType(key) {
    if (key === 'registered' || key === 'last-updated' || key === 'last-run' || key === 'modified' || key === 'files' || key === 'size' || key === 'share' || key === 'storage' || key === 'active-sites' || key === 'network-wide' || key === 'auto-updates' || key === 'missing') {
        return 'number';
    }

    return 'string';
}

function getSiteTableSortColumnIndex(row, key) {
    var table = row.closest('table.rrze-msm-table');
    var buttons = null;
    var button = null;
    var headerCell = null;
    var i = 0;

    if (!table) {
        return -1;
    }

    buttons = table.querySelectorAll('.rrze-msm-site-table-sort');

    for (i = 0; i < buttons.length; i++) {
        button = buttons[i];

        if ((button.getAttribute('data-sort-key') || '') !== key) {
            continue;
        }

        headerCell = button.closest('th, td');

        if (!headerCell || !headerCell.parentNode) {
            return -1;
        }

        return Array.prototype.indexOf.call(headerCell.parentNode.children, headerCell);
    }

    return -1;
}

function getSiteTableFallbackSortValue(row, key) {
    var columnIndex = getSiteTableSortColumnIndex(row, key);

    if (columnIndex < 0 || !row.cells || !row.cells[columnIndex]) {
        return '';
    }

    return String(row.cells[columnIndex].textContent || '').trim();
}

function getSiteTableSortValue(row, key) {
    var attributeValue = row.getAttribute('data-sort-' + key);

    if (attributeValue !== null && attributeValue !== '') {
        return attributeValue;
    }

    return getSiteTableFallbackSortValue(row, key);
}

function getSiteTableNumericSortValue(row, key) {
    var rawValue = String(getSiteTableSortValue(row, key)).trim();
    var numericValue = 0;

    rawValue = rawValue.replace(/\s+/g, '').replace(',', '.');
    numericValue = Number(rawValue);

    if (!Number.isFinite(numericValue)) {
        var germanDate = rawValue.match(/^(\d{1,2})\.(\d{1,2})\.(\d{4})(?:[T ](\d{1,2}):(\d{2}))?$/);

        if (germanDate) {
            numericValue = new Date(
                Number(germanDate[3]),
                Number(germanDate[2]) - 1,
                Number(germanDate[1]),
                Number(germanDate[4] || 0),
                Number(germanDate[5] || 0)
            ).getTime();
        }
    }

    if (!Number.isFinite(numericValue)) {
        return 0;
    }

    return numericValue;
}

function sortSiteTableRows(wrapper, rows) {
    var sortKey = getSiteTableSortKey(wrapper);
    var sortDirection = getSiteTableSortDirection(wrapper);
    var sortType = getSiteTableSortType(sortKey);

    function compareRows(left, right) {
        var leftValue = getSiteTableSortValue(left, sortKey);
        var rightValue = getSiteTableSortValue(right, sortKey);
        var comparison = 0;

        if (sortType === 'number') {
            leftValue = getSiteTableNumericSortValue(left, sortKey);
            rightValue = getSiteTableNumericSortValue(right, sortKey);

            if (leftValue > rightValue) {
                comparison = 1;
            } else if (leftValue < rightValue) {
                comparison = -1;
            }
        } else {
            comparison = String(leftValue).localeCompare(String(rightValue), 'de', { sensitivity: 'base' });
        }

        if (comparison === 0) {
            comparison = String(getSiteTableSortValue(left, 'name')).localeCompare(String(getSiteTableSortValue(right, 'name')), 'de', { sensitivity: 'base' });
        }

        return sortDirection === 'desc' ? (comparison * -1) : comparison;
    }

    rows.sort(compareRows);
}

function updateSiteTableSortButtons(wrapper) {
    var buttons = wrapper.querySelectorAll('.rrze-msm-site-table-sort');
    var sortKey = getSiteTableSortKey(wrapper);
    var sortDirection = getSiteTableSortDirection(wrapper);
    var i = 0;
    var button = null;
    var buttonKey = '';
    var indicator = null;
    var headerCell = null;

    for (i = 0; i < buttons.length; i++) {
        button = buttons[i];

        if (button.closest('.rrze-msm-site-table-wrap') !== wrapper) {
            continue;
        }

        buttonKey = button.getAttribute('data-sort-key') || '';
        indicator = button.querySelector('.rrze-msm-site-table-sort-indicator');
        headerCell = button.closest('th');
        button.classList.remove('is-active', 'is-asc', 'is-desc');

        if (headerCell) {
            headerCell.setAttribute('aria-sort', buttonKey === sortKey ? (sortDirection === 'desc' ? 'descending' : 'ascending') : 'none');
        }

        if (indicator) {
            indicator.textContent = '';
        }

        if (buttonKey === sortKey) {
            button.classList.add('is-active');
            button.classList.add(sortDirection === 'desc' ? 'is-desc' : 'is-asc');

            if (indicator) {
                indicator.textContent = sortDirection === 'desc' ? '▼' : '▲';
            }
        }
    }
}

function renderSiteTablePagination(wrapper, totalRows, perPage, currentPage) {
    var pagination = getOwnedSiteTableElementBySelector(wrapper, '.rrze-msm-site-table-pagination');
    var totalPages = Math.max(1, Math.ceil(totalRows / perPage));
    var startItem = 0;
    var endItem = 0;
    var html = '';
    var firstPageLabel = getAdminI18nString('firstPageLabel', 'First page');
    var previousPageLabel = getAdminI18nString('previousPageLabel', 'Previous page');
    var nextPageLabel = getAdminI18nString('nextPageLabel', 'Next page');
    var lastPageLabel = getAdminI18nString('lastPageLabel', 'Last page');

    if (!pagination) {
        return;
    }

    if (totalRows === 0) {
        pagination.innerHTML = '';
        return;
    }

    startItem = ((currentPage - 1) * perPage) + 1;
    endItem = Math.min(totalRows, currentPage * perPage);
    html += '<span class="displaying-num">' + String(startItem) + '–' + String(endItem) + ' / ' + String(totalRows) + '</span>';
    html += '<span class="pagination-links">';

    if (currentPage > 1) {
        html += '<button type="button" class="first-page button rrze-msm-site-table-page" data-page="1"><span class="screen-reader-text">' + escapeHtml(firstPageLabel) + '</span><span aria-hidden="true">«</span></button>';
        html += '<button type="button" class="prev-page button rrze-msm-site-table-page" data-page="' + String(currentPage - 1) + '"><span class="screen-reader-text">' + escapeHtml(previousPageLabel) + '</span><span aria-hidden="true">‹</span></button>';
    } else {
        html += '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">«</span>';
        html += '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">‹</span>';
    }

    html += '<span class="paging-input"><span class="tablenav-paging-text">' + String(currentPage) + ' / <span class="total-pages">' + String(totalPages) + '</span></span></span>';

    if (currentPage < totalPages) {
        html += '<button type="button" class="next-page button rrze-msm-site-table-page" data-page="' + String(currentPage + 1) + '"><span class="screen-reader-text">' + escapeHtml(nextPageLabel) + '</span><span aria-hidden="true">›</span></button>';
        html += '<button type="button" class="last-page button rrze-msm-site-table-page" data-page="' + String(totalPages) + '"><span class="screen-reader-text">' + escapeHtml(lastPageLabel) + '</span><span aria-hidden="true">»</span></button>';
    } else {
        html += '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">›</span>';
        html += '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">»</span>';
    }

    html += '</span>';
    pagination.innerHTML = html;
}

function renderSiteTable(wrapper) {
    var rows = [];
    var table = null;
    var tableBody = null;
    var fragment = null;
    var filteredRows = [];
    var perPage = 0;
    var currentPage = 0;
    var totalPages = 0;
    var startIndex = 0;
    var endIndex = 0;
    var i = 0;

    if (!wrapper) {
        return;
    }

    rows = getSiteTableRows(wrapper);
    table = getOwnedSiteTableElement(wrapper);

    if (!table || !table.tBodies.length) {
        return;
    }

    tableBody = table.tBodies[0];
    perPage = getSiteTablePerPage(wrapper);
    currentPage = getSiteTableCurrentPage(wrapper);

    // Server-sorted tables arrive in their final order across all pages;
    // sorting the rows of one page again would only disturb it.
    if (!wrapper.classList.contains('rrze-msm-server-sorted')) {
        sortSiteTableRows(wrapper, rows);
    }

    filteredRows = filterSiteTableRows(wrapper, rows);

    if (wrapper.classList.contains('rrze-msm-server-paginated')) {
        fragment = document.createDocumentFragment();

        for (i = 0; i < rows.length; i++) {
            fragment.appendChild(rows[i]);
            rows[i].style.display = filteredRows.indexOf(rows[i]) === -1 ? 'none' : '';
        }

        tableBody.appendChild(fragment);

        updateSiteTableSortButtons(wrapper);
        saveSiteTableState(wrapper);
        return;
    }

    totalPages = Math.max(1, Math.ceil(filteredRows.length / perPage));

    if (currentPage > totalPages) {
        currentPage = totalPages;
        wrapper.setAttribute('data-current-page', String(currentPage));
    }

    fragment = document.createDocumentFragment();

    for (i = 0; i < rows.length; i++) {
        fragment.appendChild(rows[i]);
    }

    tableBody.appendChild(fragment);

    startIndex = (currentPage - 1) * perPage;
    endIndex = startIndex + perPage;

    for (i = 0; i < rows.length; i++) {
        rows[i].style.display = 'none';
    }

    for (i = 0; i < filteredRows.length; i++) {
        filteredRows[i].style.display = (i >= startIndex && i < endIndex) ? '' : 'none';
    }

    wrapper.setAttribute('data-filtered-count', String(filteredRows.length));
    updateSiteTableSortButtons(wrapper);
    renderSiteTablePagination(wrapper, filteredRows.length, perPage, currentPage);
    saveSiteTableState(wrapper);

    if (wrapper.querySelector('.rrze-msm-select-matches')) {
        rrzeMsmUpdateSelectMatches(wrapper.closest('form'));
    }
}

/**
 * Tables with data-remember-state keep page, sort order, rows per page and
 * the folder and upload author filter in the browser tab (sessionStorage),
 * so that returning from the file details shows the same rows again.
 */
function getSiteTableStateKey(wrapper) {
    var params = new window.URLSearchParams(window.location.search);

    return 'rrze-msm-table-state:' + (params.get('page') || '') + ':' + (params.get('site_id') || '') + ':' + (wrapper.getAttribute('data-table-id') || '');
}

function getSiteTableStorage() {
    try {
        return window.sessionStorage || null;
    } catch (error) {
        return null;
    }
}

function saveSiteTableState(wrapper) {
    var storage = getSiteTableStorage();
    var perPageSelect = null;
    var state = {};

    if (!storage || !wrapper.hasAttribute('data-remember-state')) {
        return;
    }

    perPageSelect = getOwnedSiteTableElementBySelector(wrapper, '.rrze-msm-site-table-per-page');
    state = {
        page: getSiteTableCurrentPage(wrapper),
        sortKey: getSiteTableSortKey(wrapper),
        sortDirection: getSiteTableSortDirection(wrapper),
        perPage: perPageSelect ? String(perPageSelect.value) : '',
        folder: getSiteTableFolderFilter(wrapper),
        author: getSiteTableAuthorFilter(wrapper)
    };

    try {
        storage.setItem(getSiteTableStateKey(wrapper), JSON.stringify(state));
    } catch (error) {
        // Storage full or disabled: the table simply starts on page 1 next time.
    }
}

function restoreSiteTableState(wrapper) {
    var storage = getSiteTableStorage();
    var state = null;
    var perPageSelect = null;

    if (!storage || !wrapper.hasAttribute('data-remember-state')) {
        return;
    }

    try {
        state = JSON.parse(storage.getItem(getSiteTableStateKey(wrapper)) || 'null');
    } catch (error) {
        state = null;
    }

    if (!state || typeof state !== 'object') {
        return;
    }

    if (typeof state.sortKey === 'string' && state.sortKey !== '') {
        wrapper.setAttribute('data-sort-key', state.sortKey);
        wrapper.setAttribute('data-sort-direction', state.sortDirection === 'asc' ? 'asc' : 'desc');
    }

    perPageSelect = getOwnedSiteTableElementBySelector(wrapper, '.rrze-msm-site-table-per-page');

    if (perPageSelect && hasSelectOption(perPageSelect, state.perPage)) {
        perPageSelect.value = state.perPage;
    }

    restoreSiteTableFilter(wrapper, '.rrze-msm-site-table-folder-filter', 'data-folder-filter', state.folder);
    restoreSiteTableFilter(wrapper, '.rrze-msm-site-table-author-filter', 'data-author-filter', state.author);
    wrapper.setAttribute('data-current-page', String(parseInt(state.page, 10) > 0 ? parseInt(state.page, 10) : 1));
}

/** Restores a filter only if its option still exists (the folder may be gone after deleting). */
function restoreSiteTableFilter(wrapper, selector, attribute, value) {
    var select = getOwnedSiteTableElementBySelector(wrapper, selector);

    if (!select || typeof value !== 'string' || !hasSelectOption(select, value)) {
        return;
    }

    select.value = value;
    wrapper.setAttribute(attribute, value);
}

function hasSelectOption(select, value) {
    var i = 0;

    if (typeof value !== 'string' || value === '') {
        return false;
    }

    for (i = 0; i < select.options.length; i++) {
        if (select.options[i].value === value) {
            return true;
        }
    }

    return false;
}

function onSiteTableClick(event) {
    var sortButton = event.target.closest('.rrze-msm-site-table-sort');
    var pageButton = event.target.closest('.rrze-msm-site-table-page');
    var wrapper = event.currentTarget;
    var currentSortKey = '';
    var nextDirection = 'asc';
    var requestedDirection = 'asc';

    if (sortButton) {
        if (sortButton.closest('.rrze-msm-site-table-wrap') !== wrapper) {
            return;
        }

        currentSortKey = getSiteTableSortKey(wrapper);
        requestedDirection = sortButton.getAttribute('data-sort-direction') === 'desc' ? 'desc' : 'asc';

        if ((sortButton.getAttribute('data-sort-key') || '') === currentSortKey) {
            nextDirection = getSiteTableSortDirection(wrapper) === 'asc' ? 'desc' : 'asc';
        } else {
            nextDirection = requestedDirection;
        }

        if (wrapper.classList.contains('rrze-msm-server-sorted')) {
            navigateToServerSortedSiteTable(wrapper, sortButton.getAttribute('data-sort-key') || 'name', nextDirection);
            return;
        }

        wrapper.setAttribute('data-sort-key', sortButton.getAttribute('data-sort-key') || 'name');
        wrapper.setAttribute('data-sort-direction', nextDirection);
        wrapper.setAttribute('data-current-page', '1');
        renderSiteTable(wrapper);
        return;
    }

    if (pageButton && !pageButton.disabled) {
        if (pageButton.closest('.rrze-msm-site-table-wrap') !== wrapper) {
            return;
        }

        wrapper.setAttribute('data-current-page', pageButton.getAttribute('data-page') || '1');
        renderSiteTable(wrapper);
    }
}

// Server-paginated site tables are sorted on the server across all pages;
// sorting only the rows of the current page would show a wrong order.
function navigateToServerSortedSiteTable(wrapper, sortKey, sortDirection) {
    var tableId = wrapper.getAttribute('data-table-id') || '';
    var url = null;

    if (tableId === '') {
        return;
    }

    url = new window.URL(window.location.href);
    url.searchParams.set('rrze_msm_' + tableId + '_sort', sortKey);
    url.searchParams.set('rrze_msm_' + tableId + '_order', sortDirection);
    url.searchParams.delete('rrze_msm_' + tableId + '_page');
    url.hash = 'rrze-msm-site-table-' + tableId;
    window.location.assign(url.toString());
}

function onSiteTablePerPageChange(event) {
    var wrapper = event.currentTarget.closest('.rrze-msm-site-table-wrap');
    var tableId = '';
    var url = null;

    if (!wrapper) {
        return;
    }

    if (wrapper.classList.contains('rrze-msm-server-paginated')) {
        tableId = wrapper.getAttribute('data-table-id') || '';

        if (tableId === '') {
            return;
        }

        url = new window.URL(window.location.href);
        url.searchParams.set('rrze_msm_' + tableId + '_per_page', event.currentTarget.value);
        url.searchParams.delete('rrze_msm_' + tableId + '_page');
        url.hash = 'rrze-msm-site-table-' + tableId;
        window.location.assign(url.toString());
        return;
    }

    wrapper.setAttribute('data-current-page', '1');
    renderSiteTable(wrapper);
}

function onSiteTableSearchInput(event) {
    var wrapper = event.currentTarget.closest('.rrze-msm-site-table-wrap');

    if (!wrapper) {
        return;
    }

    wrapper.setAttribute('data-current-page', '1');
    renderSiteTable(wrapper);
    rrzeMsmAnnounceSiteTableFilter(wrapper);
}

function onSiteTableStatusFilterChange(event) {
    var wrapper = event.currentTarget.closest('.rrze-msm-site-table-wrap');

    if (!wrapper) {
        return;
    }

    wrapper.setAttribute('data-current-page', '1');
    renderSiteTable(wrapper);
    rrzeMsmAnnounceSiteTableFilter(wrapper);
}

/**
 * Applies the folder and upload author filter. Checked rows outside the
 * filter are unchecked, so that bulk actions only affect the filtered rows.
 */
function onSiteTableFolderFilterApply(event) {
    var button = event.currentTarget;
    var wrapper = button ? button.closest('.rrze-msm-site-table-wrap') : null;
    var folderSelect = null;
    var authorSelect = null;
    var rows = [];
    var checkbox = null;
    var i = 0;

    if (!wrapper) {
        return;
    }

    folderSelect = getOwnedSiteTableElementBySelector(wrapper, '.rrze-msm-site-table-folder-filter');
    authorSelect = getOwnedSiteTableElementBySelector(wrapper, '.rrze-msm-site-table-author-filter');
    setSiteTableFilterAttribute(wrapper, 'data-folder-filter', folderSelect);
    setSiteTableFilterAttribute(wrapper, 'data-author-filter', authorSelect);
    rows = getSiteTableRows(wrapper);

    for (i = 0; i < rows.length; i++) {
        checkbox = rows[i].querySelector('input[type="checkbox"]');

        if (checkbox && !isSiteTableRowInFilter(wrapper, rows[i])) {
            checkbox.checked = false;
        }
    }

    wrapper.setAttribute('data-current-page', '1');
    renderSiteTable(wrapper);
    rrzeMsmAnnounceSiteTableFilter(wrapper);

    if (typeof rrzeMsmUpdateOrphanSelectionButtons === 'function' && wrapper.closest('form')) {
        rrzeMsmUpdateOrphanSelectionButtons(wrapper.closest('form'));
    }
}

function setSiteTableFilterAttribute(wrapper, attribute, select) {
    var value = select ? String(select.value) : '__all';

    if (value === '__all') {
        wrapper.removeAttribute(attribute);
    } else {
        wrapper.setAttribute(attribute, value);
    }
}

function isSiteTableRowInFilter(wrapper, row) {
    var folderFilter = getSiteTableFolderFilter(wrapper);
    var authorFilter = getSiteTableAuthorFilter(wrapper);

    if (folderFilter !== null && (row.getAttribute('data-folder') || '') !== folderFilter) {
        return false;
    }

    return authorFilter === null || (row.getAttribute('data-author') || '') === authorFilter;
}

function initSiteTables() {
    var wrappers = document.querySelectorAll('.rrze-msm-site-table-wrap');
    var i = 0;
    var searchInput = null;
    var statusFilter = null;
    var folderFilterButton = null;
    var perPageSelect = null;

    for (i = 0; i < wrappers.length; i++) {
        wrappers[i].addEventListener('click', onSiteTableClick);

        perPageSelect = getOwnedSiteTableElementBySelector(wrappers[i], '.rrze-msm-site-table-per-page');

        if (perPageSelect) {
            perPageSelect.addEventListener('change', onSiteTablePerPageChange);
        }

        searchInput = getOwnedSiteTableElementBySelector(wrappers[i], '.rrze-msm-site-table-search');

        if (searchInput) {
            searchInput.addEventListener('input', onSiteTableSearchInput);
        }

        statusFilter = getOwnedSiteTableElementBySelector(wrappers[i], '.rrze-msm-site-table-status-filter');

        if (statusFilter) {
            statusFilter.addEventListener('change', onSiteTableStatusFilterChange);
        }

        folderFilterButton = getOwnedSiteTableElementBySelector(wrappers[i], '.rrze-msm-site-table-folder-filter-apply');

        if (folderFilterButton) {
            folderFilterButton.addEventListener('click', onSiteTableFolderFilterApply);
        }

        restoreSiteTableState(wrappers[i]);
        renderSiteTable(wrappers[i]);
    }
}

function restoreSiteTableAnchorFocus() {
    var anchorId = window.location.hash.replace(/^#/, '');
    var table = null;

    if (anchorId.indexOf('rrze-msm-site-table-') !== 0) {
        return;
    }

    table = document.getElementById(anchorId);

    if (!table) {
        return;
    }

    table.focus({preventScroll: true});
}

function setModeButtonState(button, mode, label) {
    var nextMode = mode === 'dark' ? 'light' : 'dark';

    button.setAttribute('data-next-mode', nextMode);
    button.textContent = label;
}

function applyColorMode(mode) {
    var root = document.querySelector('.rrze-multisite-manager-admin');
    var body = document.body;

    if (!root) {
        return;
    }

    root.classList.remove('rrze-msm-mode-light', 'rrze-msm-mode-dark');
    root.classList.add('rrze-msm-mode-' + mode);

    if (body) {
        body.classList.add('rrze-msm-admin');
        body.classList.remove('rrze-msm-mode-light', 'rrze-msm-mode-dark');
        body.classList.add('rrze-msm-mode-' + mode);
    }
}

function onModeToggleClick(event) {
    var config = getAdminConfig();
    var button = event.currentTarget;
    var nextMode = button.getAttribute('data-next-mode') || 'dark';
    var nextLabel = '';

    if (!config) {
        return;
    }

    nextLabel = nextMode === 'dark' ? config.lightModeLabel : config.darkModeLabel;
    setCookie(getColorModeCookieName(), nextMode, 365);
    applyColorMode(nextMode);
    setModeButtonState(button, nextMode, nextLabel);
}

function initModeToggle() {
    var button = document.querySelector('.rrze-msm-mode-toggle');

    if (!button) {
        return;
    }

    button.addEventListener('click', onModeToggleClick);
}

function escapeHtml(value) {
    return String(value || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function getSiteSearchInput() {
    return document.querySelector('#rrze-msm-site-search');
}

function getSiteSearchResults() {
    return document.querySelector('#rrze-msm-site-search-results');
}

function clearSiteSearchResults() {
    var results = getSiteSearchResults();

    if (!results) {
        return;
    }

    results.innerHTML = '';
}

function renderSiteSearchResults(items) {
    var config = getAdminConfig();
    var results = getSiteSearchResults();
    var html = '';
    var i = 0;
    var item = null;
    var targetUrl = '';

    if (!results || !config) {
        return;
    }

    if (!Array.isArray(items) || items.length === 0) {
        results.innerHTML = '<p class="rrze-msm-site-search-empty">' + String(config.siteSearchNoResults || '') + '</p>';
        rrzeMsmSpeakSearchResultCount(0, config.siteSearchNoResults);
        return;
    }

    html += '<ul class="rrze-msm-site-search-list">';

    for (i = 0; i < items.length; i++) {
        item = items[i];
        targetUrl = String(config.siteSearchBaseUrl || config.siteDetailsBaseUrl || '') + '&site_id=' + String(item.id || '');
        html += '<li class="rrze-msm-site-search-item">';
        html += '<a href="' + escapeHtml(targetUrl) + '">';
        html += '<strong>' + escapeHtml(item.name || '') + '</strong>';
        html += '<span>' + escapeHtml(item.url || '') + '</span>';
        html += '</a>';
        html += '</li>';
    }

    html += '</ul>';
    results.innerHTML = html;
    rrzeMsmSpeakSearchResultCount(items.length, '');
}

function fetchSiteSearchResults(query) {
    var config = getAdminConfig();
    var url = '';

    if (!config) {
        return;
    }

    url = String(config.ajaxUrl || '') + '?action=rrze_msm_search_sites&nonce=' + encodeURIComponent(String(config.siteSearchNonce || '')) + '&q=' + encodeURIComponent(query);

    fetch(url, {
        credentials: 'same-origin'
    }).then(function (response) {
        return response.json();
    }).then(function (payload) {
        if (!payload || payload.success !== true || !payload.data) {
            clearSiteSearchResults();
            return;
        }

        renderSiteSearchResults(payload.data.results || []);
    }).catch(clearSiteSearchResults);
}

function onSiteSearchInput() {
    var config = getAdminConfig();
    var input = getSiteSearchInput();
    var query = '';
    var minLength = 3;

    if (!config || !input) {
        return;
    }

    query = String(input.value || '').trim();
    minLength = parseInt(String(config.siteSearchMinLength || '3'), 10);

    if (isNaN(minLength) || minLength < 1) {
        minLength = 3;
    }

    if (query.length < minLength) {
        clearSiteSearchResults();
        if (rrzeMsmSiteSearchTimer) {
            window.clearTimeout(rrzeMsmSiteSearchTimer);
            rrzeMsmSiteSearchTimer = 0;
        }
        return;
    }

    if (rrzeMsmSiteSearchTimer) {
        window.clearTimeout(rrzeMsmSiteSearchTimer);
    }

    rrzeMsmSiteSearchTimer = window.setTimeout(function () {
        fetchSiteSearchResults(query);
    }, rrzeMsmSearchDelay);
}

function initSiteSearch() {
    var input = getSiteSearchInput();

    if (!input) {
        return;
    }

    input.addEventListener('input', onSiteSearchInput);
}

function getSiteMediaSearchInput() {
    return document.querySelector('#rrze-msm-attachment-search');
}

function getSiteMediaSearchResults() {
    return document.querySelector('#rrze-msm-attachment-search-results');
}

function getSiteMediaSearchStatus() {
    return document.querySelector('#rrze-msm-attachment-search-status');
}

function clearSiteMediaSearchResults(message) {
    var results = getSiteMediaSearchResults();
    var status = getSiteMediaSearchStatus();

    if (results) {
        results.innerHTML = '';
        results.hidden = true;
    }

    if (status) {
        status.textContent = message || '';
    }
}

function renderSiteMediaSearchResults(items) {
    var results = getSiteMediaSearchResults();
    var status = getSiteMediaSearchStatus();
    var item = null;
    var option = null;
    var label = '';
    var i = 0;

    if (!results) {
        return;
    }

    results.innerHTML = '';

    for (i = 0; i < items.length; i++) {
        item = items[i] || {};
        option = document.createElement('option');
        option.value = String(item.id || '');
        label = String(item.title || '') + ' (ID ' + String(item.id || '') + ')';

        if (item.mime_type) {
            label += ' - ' + String(item.mime_type);
        }

        option.textContent = label;
        results.appendChild(option);
    }

    results.hidden = items.length === 0;

    if (status) {
        // Singular and plural text from the server (wp_localize_script).
        status.textContent = items.length > 0
            ? (items.length === 1
                ? getAdminI18nString('siteMediaSearchResultsOne', '%s media file found.')
                : getAdminI18nString('siteMediaSearchResultsMany', '%s media files found.')
            ).replace('%s', String(items.length))
            : getAdminI18nString('siteMediaSearchNoResults', 'No media files found.');
    }
}

function fetchSiteMediaSearchResults(query) {
    var config = getAdminConfig();
    var input = getSiteMediaSearchInput();
    var form = input ? input.closest('form') : null;
    var siteIdInput = form ? form.querySelector('input[name="site_id"]') : null;
    var url = '';
    var siteId = 0;

    if (!config || !siteIdInput) {
        return;
    }

    siteId = parseInt(String(siteIdInput.value || '0'), 10);

    if (isNaN(siteId) || siteId < 1) {
        clearSiteMediaSearchResults();
        return;
    }

    if (getSiteMediaSearchStatus()) {
        getSiteMediaSearchStatus().textContent = getAdminI18nString('siteMediaSearchRunning', 'Searching media library ...');
    }

    url = String(config.ajaxUrl || '') + '?action=rrze_msm_search_site_media&nonce=' + encodeURIComponent(String(config.siteMediaSearchNonce || '')) + '&site_id=' + encodeURIComponent(String(siteId)) + '&q=' + encodeURIComponent(query);

    fetch(url, {
        credentials: 'same-origin'
    }).then(function (response) {
        return response.json();
    }).then(function (payload) {
        if (!payload || payload.success !== true || !payload.data) {
            clearSiteMediaSearchResults(getAdminI18nString('siteMediaSearchFailed', 'The media library could not be searched.'));
            return;
        }

        renderSiteMediaSearchResults(payload.data.results || []);
    }).catch(function () {
        clearSiteMediaSearchResults(getAdminI18nString('siteMediaSearchFailed', 'The media library could not be searched.'));
    });
}

function onSiteMediaSearchInput() {
    var config = getAdminConfig();
    var input = getSiteMediaSearchInput();
    var query = '';
    var minLength = 3;

    if (!config || !input) {
        return;
    }

    query = String(input.value || '').trim();
    minLength = parseInt(String(config.siteMediaSearchMinLength || '3'), 10);

    if (isNaN(minLength) || minLength < 1) {
        minLength = 3;
    }

    if (query.length < minLength) {
        clearSiteMediaSearchResults();
        window.clearTimeout(rrzeMsmSiteMediaSearchTimer);
        return;
    }

    window.clearTimeout(rrzeMsmSiteMediaSearchTimer);
    rrzeMsmSiteMediaSearchTimer = window.setTimeout(function () {
        fetchSiteMediaSearchResults(query);
    }, rrzeMsmSearchDelay);
}

function runSiteMediaSearch() {
    var config = getAdminConfig();
    var input = getSiteMediaSearchInput();
    var query = '';
    var minLength = 3;

    if (!config || !input) {
        return;
    }

    query = String(input.value || '').trim();
    minLength = parseInt(String(config.siteMediaSearchMinLength || '3'), 10);

    if (isNaN(minLength) || minLength < 1) {
        minLength = 3;
    }

    if (query.length < minLength) {
        clearSiteMediaSearchResults();
        return;
    }

    window.clearTimeout(rrzeMsmSiteMediaSearchTimer);
    fetchSiteMediaSearchResults(query);
}

function onSiteMediaSearchButtonClick() {
    runSiteMediaSearch();
}

function onSiteMediaSearchKeydown(event) {
    if (event.key !== 'Enter') {
        return;
    }

    event.preventDefault();
    runSiteMediaSearch();
}

function onSiteMediaSearchResultChange(event) {
    var attachmentIdInput = document.querySelector('#rrze-msm-debug-attachment-id');

    if (!attachmentIdInput || !event.currentTarget.value) {
        return;
    }

    attachmentIdInput.value = event.currentTarget.value;
}

function initSiteMediaSearch() {
    var input = getSiteMediaSearchInput();
    var results = getSiteMediaSearchResults();
    var submit = document.querySelector('#rrze-msm-attachment-search-submit');

    if (input) {
        input.addEventListener('input', onSiteMediaSearchInput);
        input.addEventListener('keydown', onSiteMediaSearchKeydown);
    }

    if (results) {
        results.addEventListener('change', onSiteMediaSearchResultChange);
    }

    if (submit) {
        submit.addEventListener('click', onSiteMediaSearchButtonClick);
    }
}

function getPluginSearchInput() {
    return document.querySelector('#rrze-msm-plugin-search');
}

function getPluginSearchResults() {
    return document.querySelector('#rrze-msm-plugin-search-results');
}

function clearPluginSearchResults() {
    var results = getPluginSearchResults();

    if (!results) {
        return;
    }

    results.innerHTML = '';
}

function renderPluginSearchResults(items) {
    var config = getAdminConfig();
    var results = getPluginSearchResults();
    var html = '';
    var i = 0;
    var item = null;
    var targetUrl = '';

    if (!results || !config) {
        return;
    }

    if (!Array.isArray(items) || items.length === 0) {
        results.innerHTML = '<p class="rrze-msm-site-search-empty">' + String(config.pluginSearchNoResults || '') + '</p>';
        rrzeMsmSpeakSearchResultCount(0, config.pluginSearchNoResults);
        return;
    }

    html += '<ul class="rrze-msm-site-search-list">';

    for (i = 0; i < items.length; i++) {
        item = items[i];
        targetUrl = String(config.pluginDetailsBaseUrl || '') + '&plugin=' + encodeURIComponent(String(item.id || ''));
        html += '<li class="rrze-msm-site-search-item">';
        html += '<a href="' + escapeHtml(targetUrl) + '">';
        html += '<strong>' + escapeHtml(item.name || '') + '</strong>';
        html += '<span>' + escapeHtml(item.file || '') + '</span>';
        html += '</a>';
        html += '</li>';
    }

    html += '</ul>';
    results.innerHTML = html;
    rrzeMsmSpeakSearchResultCount(items.length, '');
}

function fetchPluginSearchResults(query) {
    var config = getAdminConfig();
    var url = '';

    if (!config) {
        return;
    }

    url = String(config.ajaxUrl || '') + '?action=rrze_msm_search_plugins&nonce=' + encodeURIComponent(String(config.pluginSearchNonce || '')) + '&q=' + encodeURIComponent(query);

    fetch(url, {
        credentials: 'same-origin'
    }).then(function (response) {
        return response.json();
    }).then(function (payload) {
        if (!payload || payload.success !== true || !payload.data) {
            clearPluginSearchResults();
            return;
        }

        renderPluginSearchResults(payload.data.results || []);
    }).catch(clearPluginSearchResults);
}

function onPluginSearchInput() {
    var config = getAdminConfig();
    var input = getPluginSearchInput();
    var query = '';
    var minLength = 3;

    if (!config || !input) {
        return;
    }

    query = String(input.value || '').trim();
    minLength = parseInt(String(config.pluginSearchMinLength || '3'), 10);

    if (isNaN(minLength) || minLength < 1) {
        minLength = 3;
    }

    if (query.length < minLength) {
        clearPluginSearchResults();
        if (rrzeMsmPluginSearchTimer) {
            window.clearTimeout(rrzeMsmPluginSearchTimer);
            rrzeMsmPluginSearchTimer = 0;
        }
        return;
    }

    if (rrzeMsmPluginSearchTimer) {
        window.clearTimeout(rrzeMsmPluginSearchTimer);
    }

    rrzeMsmPluginSearchTimer = window.setTimeout(function () {
        fetchPluginSearchResults(query);
    }, rrzeMsmSearchDelay);
}

function initPluginSearch() {
    var input = getPluginSearchInput();

    if (!input) {
        return;
    }

    input.addEventListener('input', onPluginSearchInput);
}

function getThemeSearchInput() {
    return document.querySelector('#rrze-msm-theme-search');
}

function getThemeSearchResults() {
    return document.querySelector('#rrze-msm-theme-search-results');
}

function clearThemeSearchResults() {
    var results = getThemeSearchResults();

    if (!results) {
        return;
    }

    results.innerHTML = '';
}

function renderThemeSearchResults(items) {
    var config = getAdminConfig();
    var results = getThemeSearchResults();
    var html = '';
    var i = 0;
    var item = null;
    var targetUrl = '';

    if (!results || !config) {
        return;
    }

    if (!Array.isArray(items) || items.length === 0) {
        results.innerHTML = '<p class="rrze-msm-site-search-empty">' + String(config.themeSearchNoResults || '') + '</p>';
        rrzeMsmSpeakSearchResultCount(0, config.themeSearchNoResults);
        return;
    }

    html += '<ul class="rrze-msm-site-search-list">';

    for (i = 0; i < items.length; i++) {
        item = items[i];
        targetUrl = String(config.themeDetailsBaseUrl || '') + '&theme=' + encodeURIComponent(String(item.id || ''));
        html += '<li class="rrze-msm-site-search-item">';
        html += '<a href="' + escapeHtml(targetUrl) + '">';
        html += '<strong>' + escapeHtml(item.name || '') + '</strong>';
        html += '<span>' + escapeHtml(item.stylesheet || '') + '</span>';
        html += '</a>';
        html += '</li>';
    }

    html += '</ul>';
    results.innerHTML = html;
    rrzeMsmSpeakSearchResultCount(items.length, '');
}

function fetchThemeSearchResults(query) {
    var config = getAdminConfig();
    var url = '';

    if (!config) {
        return;
    }

    url = String(config.ajaxUrl || '') + '?action=rrze_msm_search_themes&nonce=' + encodeURIComponent(String(config.themeSearchNonce || '')) + '&q=' + encodeURIComponent(query);

    fetch(url, {
        credentials: 'same-origin'
    }).then(function (response) {
        return response.json();
    }).then(function (payload) {
        if (!payload || payload.success !== true || !payload.data) {
            clearThemeSearchResults();
            return;
        }

        renderThemeSearchResults(payload.data.results || []);
    }).catch(clearThemeSearchResults);
}

function onThemeSearchInput() {
    var config = getAdminConfig();
    var input = getThemeSearchInput();
    var query = '';
    var minLength = 3;

    if (!config || !input) {
        return;
    }

    query = String(input.value || '').trim();
    minLength = parseInt(String(config.themeSearchMinLength || '3'), 10);

    if (isNaN(minLength) || minLength < 1) {
        minLength = 3;
    }

    if (query.length < minLength) {
        clearThemeSearchResults();
        if (rrzeMsmThemeSearchTimer) {
            window.clearTimeout(rrzeMsmThemeSearchTimer);
            rrzeMsmThemeSearchTimer = 0;
        }
        return;
    }

    if (rrzeMsmThemeSearchTimer) {
        window.clearTimeout(rrzeMsmThemeSearchTimer);
    }

    rrzeMsmThemeSearchTimer = window.setTimeout(function () {
        fetchThemeSearchResults(query);
    }, rrzeMsmSearchDelay);
}

function initThemeSearch() {
    var input = getThemeSearchInput();

    if (!input) {
        return;
    }

    input.addEventListener('input', onThemeSearchInput);
}

function updateReadmeToggle(container, expanded) {
    var collapsed = container.querySelector('.rrze-msm-readme-toggle-collapsed');
    var content = container.querySelector('.rrze-msm-readme-toggle-content');
    var buttons = container.querySelectorAll('.rrze-msm-readme-toggle-button');
    var i = 0;

    if (collapsed) {
        collapsed.hidden = expanded;
    }

    if (content) {
        content.hidden = !expanded;
    }

    for (i = 0; i < buttons.length; i++) {
        buttons[i].setAttribute('aria-expanded', expanded ? 'true' : 'false');
    }
}

function onReadmeToggleClick(event) {
    var button = event.currentTarget;
    var readmeId = button.getAttribute('data-readme-id') || '';
    var container = null;
    var expanded = false;

    if (readmeId === '') {
        return;
    }

    container = document.querySelector('.rrze-msm-readme-toggle[data-readme-id="' + readmeId + '"]');

    if (!container) {
        return;
    }

    expanded = button.getAttribute('aria-expanded') !== 'true';
    updateReadmeToggle(container, expanded);
}

function initReadmeToggles() {
    var buttons = document.querySelectorAll('.rrze-msm-readme-toggle-button');
    var i = 0;

    for (i = 0; i < buttons.length; i++) {
        buttons[i].addEventListener('click', onReadmeToggleClick);
    }
}

function updatePluginSitesTextToggle(container, expanded) {
    var buttons = [];
    var i = 0;
    var details = null;
    var collapsed = null;

    if (!container) {
        return;
    }

    buttons = container.querySelectorAll('.rrze-msm-plugin-sites-toggle-text');
    details = container.querySelector('.rrze-msm-plugin-sites-details');
    collapsed = container.querySelector('.rrze-msm-plugin-sites-collapsed');

    for (i = 0; i < buttons.length; i++) {
        buttons[i].setAttribute('aria-expanded', expanded ? 'true' : 'false');
        buttons[i].textContent = i === 0 && expanded ? '▼ Websites anzeigen' : (i === 0 ? '▼ Websites anzeigen' : '▲ Websites verbergen');
    }

    if (collapsed) {
        collapsed.hidden = expanded;
    }

    if (details) {
        details.hidden = !expanded;
    }
}

function onPluginSitesTextToggleClick(event) {
    var button = event.currentTarget;
    var toggleId = button.getAttribute('data-plugin-sites-id') || '';
    var container = null;
    var expanded = false;

    if (toggleId === '') {
        return;
    }

    container = document.querySelector('.rrze-msm-plugin-sites-inline[data-plugin-sites-id="' + toggleId + '"]');

    if (!container) {
        return;
    }

    expanded = button.getAttribute('aria-expanded') !== 'true';
    updatePluginSitesTextToggle(container, expanded);
}

function initPluginSitesTextToggles() {
    var buttons = document.querySelectorAll('.rrze-msm-plugin-sites-toggle-text');
    var i = 0;

    for (i = 0; i < buttons.length; i++) {
        buttons[i].addEventListener('click', onPluginSitesTextToggleClick);
    }
}

function updatePluginSitesPager(container) {
    var currentPage = parseInt(container.getAttribute('data-current-page') || '1', 10);
    var totalPages = parseInt(container.getAttribute('data-total-pages') || '1', 10);
    var prevButton = container.querySelector('.rrze-msm-plugin-sites-page[data-direction="prev"]');
    var nextButton = container.querySelector('.rrze-msm-plugin-sites-page[data-direction="next"]');
    var label = container.querySelector('.rrze-msm-plugin-sites-page-label');
    var items = [];
    var i = 0;

    if (isNaN(currentPage) || currentPage < 1) {
        currentPage = 1;
    }

    if (isNaN(totalPages) || totalPages < 1) {
        totalPages = 1;
    }

    items = container.parentNode.querySelectorAll('.rrze-msm-plugin-sites-list li');

    for (i = 0; i < items.length; i++) {
        items[i].hidden = String(items[i].getAttribute('data-page') || '1') !== String(currentPage);
    }

    if (prevButton) {
        prevButton.disabled = currentPage <= 1;
        prevButton.setAttribute('aria-disabled', currentPage <= 1 ? 'true' : 'false');
    }

    if (nextButton) {
        nextButton.disabled = currentPage >= totalPages;
        nextButton.setAttribute('aria-disabled', currentPage >= totalPages ? 'true' : 'false');
    }

    if (label) {
        label.textContent = replaceNumberedPlaceholders(
            getAdminI18nString('pageOfLabel', 'Page %1$s of %2$s'),
            [String(currentPage), String(totalPages)]
        );
    }
}

function onPluginSitesPageClick(event) {
    var button = event.currentTarget;
    var container = button.closest('.rrze-msm-plugin-sites-pagination');
    var currentPage = 1;
    var totalPages = 1;
    var direction = '';

    if (!container || button.disabled) {
        return;
    }

    currentPage = parseInt(container.getAttribute('data-current-page') || '1', 10);
    totalPages = parseInt(container.getAttribute('data-total-pages') || '1', 10);
    direction = button.getAttribute('data-direction') || '';

    if (isNaN(currentPage) || currentPage < 1) {
        currentPage = 1;
    }

    if (isNaN(totalPages) || totalPages < 1) {
        totalPages = 1;
    }

    if (direction === 'prev' && currentPage > 1) {
        currentPage--;
    }

    if (direction === 'next' && currentPage < totalPages) {
        currentPage++;
    }

    container.setAttribute('data-current-page', String(currentPage));
    updatePluginSitesPager(container);
}

function initPluginSitesPagers() {
    var containers = document.querySelectorAll('.rrze-msm-plugin-sites-pagination');
    var buttons = document.querySelectorAll('.rrze-msm-plugin-sites-page');
    var i = 0;

    for (i = 0; i < containers.length; i++) {
        updatePluginSitesPager(containers[i]);
    }

    for (i = 0; i < buttons.length; i++) {
        buttons[i].addEventListener('click', onPluginSitesPageClick);
    }
}

function updateOptionEditFormState(form) {
    var field = null;
    var submit = null;
    var initialValue = '';
    var currentValue = '';

    if (!form) {
        return;
    }

    field = form.querySelector('input[name="option_raw_value"], textarea[name="option_raw_value"]');
    submit = form.querySelector('.rrze-msm-option-save-button');

    if (!field || !submit) {
        return;
    }

    initialValue = form.getAttribute('data-initial-value') || '';
    currentValue = field.value || '';

    if (currentValue !== initialValue) {
        submit.hidden = false;
        return;
    }

    submit.hidden = true;
}

function onOptionEditFieldChange(event) {
    var field = event.currentTarget;
    var form = null;

    if (!field) {
        return;
    }

    form = field.closest('.rrze-msm-option-edit-form');
    updateOptionEditFormState(form);
}

function initOptionEditForms() {
    var forms = document.querySelectorAll('.rrze-msm-option-edit-form');
    var form = null;
    var field = null;
    var i = 0;

    for (i = 0; i < forms.length; i++) {
        form = forms[i];
        field = form.querySelector('input[name="option_raw_value"], textarea[name="option_raw_value"]');

        if (!field) {
            continue;
        }

        field.addEventListener('input', onOptionEditFieldChange);
        field.addEventListener('change', onOptionEditFieldChange);
        updateOptionEditFormState(form);
    }
}

function getFullDataCleanupRunner() {
    return document.getElementById('rrze-msm-full-data-cleanup');
}

function formatFullDataCleanupNumber(value) {
    return Number(value || 0).toLocaleString();
}

function replaceNumberedPlaceholders(template, values) {
    var result = String(template || '');
    var index = 0;

    for (index = 0; index < values.length; index++) {
        result = result.replace('%' + String(index + 1) + '$s', String(values[index]));
    }

    return result;
}

function updateFullDataCleanupRunner(status) {
    var runner = getFullDataCleanupRunner();
    var config = getAdminConfig();
    var statusElement = null;
    var progressElement = null;
    var deletedElement = null;
    var siteOffset = 0;
    var siteTotal = 0;

    if (!runner || !status) {
        return;
    }

    statusElement = runner.querySelector('[data-full-cleanup-status]');
    progressElement = runner.querySelector('[data-full-cleanup-progress]');
    deletedElement = runner.querySelector('[data-full-cleanup-deleted]');
    siteOffset = Math.min(Number(status.site_offset || 0), Number(status.site_total || 0));
    siteTotal = Number(status.site_total || 0);

    if (statusElement) {
        statusElement.textContent = String(status.status || '') === 'complete'
            ? String((config && config.fullDataCleanupCompleted) || '')
            : String(status.message || '');
    }

    if (progressElement) {
        progressElement.textContent = replaceNumberedPlaceholders(
            String((config && config.fullDataCleanupProgress) || ''),
            [formatFullDataCleanupNumber(siteOffset), formatFullDataCleanupNumber(siteTotal)]
        );
    }

    if (deletedElement) {
        deletedElement.textContent = replaceNumberedPlaceholders(
            String((config && config.fullDataCleanupDeleted) || ''),
            [
                formatFullDataCleanupNumber(status.deleted_transient_values),
                formatFullDataCleanupNumber(status.deleted_transient_timeouts),
                formatFullDataCleanupNumber(status.deleted_site_options)
            ]
        );
    }
}

function runFullDataCleanupBatch() {
    var runner = getFullDataCleanupRunner();
    var config = getAdminConfig();
    var url = '';

    if (!runner || !config || runner.getAttribute('data-auto-run') !== '1') {
        return;
    }

    url = String(config.ajaxUrl || '') + '?action=rrze_msm_run_full_data_cleanup_batch&nonce=' + encodeURIComponent(String(config.fullDataCleanupNonce || ''));

    fetch(url, { credentials: 'same-origin' })
        .then(function (response) {
            return response.json();
        })
        .then(function (response) {
            var status = response && response.data ? response.data : null;
            var delay = 500;

            if (!response || response.success !== true || !status) {
                throw new Error('cleanup_request_failed');
            }

            updateFullDataCleanupRunner(status);

            if (String(status.status || '') === 'complete') {
                runner.setAttribute('data-auto-run', '0');
                window.setTimeout(function () {
                    window.location.reload();
                }, 600);
                return;
            }

            if (String(status.status || '') === 'waiting') {
                delay = 3000;
            }

            window.setTimeout(runFullDataCleanupBatch, delay);
        })
        .catch(function () {
            var statusElement = runner.querySelector('[data-full-cleanup-status]');

            if (statusElement) {
                statusElement.textContent = String((config && config.fullDataCleanupFailed) || '');
            }

            window.setTimeout(runFullDataCleanupBatch, 3000);
        });
}

function initFullDataCleanupRunner() {
    if (getFullDataCleanupRunner()) {
        runFullDataCleanupBatch();
    }
}

function requestScheduleInitialization(dialog, action, data) {
    var body = new URLSearchParams();
    var key = '';

    data = data || {};
    body.append('action', action);
    body.append('nonce', String(dialog.getAttribute('data-nonce') || ''));
    body.append('analysis_type', String(dialog.getAttribute('data-analysis-type') || ''));

    for (key in data) {
        if (Object.prototype.hasOwnProperty.call(data, key)) {
            body.append(key, String(data[key]));
        }
    }

    return fetch(String(dialog.getAttribute('data-ajax-url') || ''), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
        body: body.toString()
    }).then(function (response) {
        return response.json();
    }).then(function (response) {
        if (!response || response.success !== true || !response.data) {
            throw new Error('schedule_initialization_request_failed');
        }

        return response.data;
    });
}

function updateScheduleInitializationProgress(dialog, progress) {
    var processed = dialog.querySelector('[data-schedule-initialization-processed]');
    var total = dialog.querySelector('[data-schedule-initialization-total]');
    var created = dialog.querySelector('[data-schedule-initialization-created]');
    var status = dialog.querySelector('[data-schedule-initialization-status]');

    if (processed) {
        processed.textContent = String(progress.processed || 0);
    }

    if (total) {
        total.textContent = String(progress.total || 0);
    }

    if (created) {
        created.textContent = String(progress.initialized || 0);
    }

    if (status) {
        status.textContent = progress.complete
            ? String(dialog.getAttribute('data-completed-text') || '')
            : String(dialog.getAttribute('data-running-text') || '');
    }
}

function runScheduleInitializationBatch(dialog, runId) {
    requestScheduleInitialization(dialog, 'rrze_msm_run_analysis_schedule_initialization_batch', {run_id: runId})
        .then(function (progress) {
            var reload = dialog.querySelector('[data-schedule-initialization-reload]');
            var close = dialog.querySelector('[data-schedule-initialization-close]');

            updateScheduleInitializationProgress(dialog, progress);

            if (progress.complete) {
                if (reload) {
                    reload.removeAttribute('hidden');
                }

                if (close) {
                    close.textContent = close.getAttribute('data-close-label') || close.textContent;
                    close.disabled = false;
                }
                return;
            }

            window.setTimeout(function () {
                runScheduleInitializationBatch(dialog, runId);
            }, progress.busy ? 1000 : 150);
        })
        .catch(function () {
            var status = dialog.querySelector('[data-schedule-initialization-status]');
            var close = dialog.querySelector('[data-schedule-initialization-close]');

            if (status) {
                status.textContent = String(dialog.getAttribute('data-failed-text') || '');
            }

            if (close) {
                close.disabled = false;
            }
        });
}

function initScheduleInitializationDialogs() {
    var openButtons = document.querySelectorAll('.rrze-msm-open-schedule-initialization-dialog');
    var dialogs = document.querySelectorAll('.rrze-msm-schedule-initialization-dialog');
    var index = 0;

    for (index = 0; index < openButtons.length; index++) {
        openButtons[index].addEventListener('click', function (event) {
            var dialog = document.getElementById(event.currentTarget.getAttribute('data-dialog-id') || '');

            if (dialog && typeof dialog.showModal === 'function') {
                dialog.showModal();
            }
        });
    }

    for (index = 0; index < dialogs.length; index++) {
        (function (dialog) {
            var confirmation = dialog.querySelector('[data-schedule-initialization-confirm]');
            var start = dialog.querySelector('[data-schedule-initialization-start]');
            var progress = dialog.querySelector('.rrze-msm-schedule-initialization-progress');
            var confirmationContainer = dialog.querySelector('[data-schedule-initialization-confirmation]');
            var reload = dialog.querySelector('[data-schedule-initialization-reload]');

            if (confirmation && start) {
                confirmation.addEventListener('change', function () {
                    start.disabled = !confirmation.checked;
                });

                start.addEventListener('click', function () {
                    var close = dialog.querySelector('[data-schedule-initialization-close]');

                    start.disabled = true;

                    if (close) {
                        close.disabled = true;
                    }

                    if (progress) {
                        progress.removeAttribute('hidden');
                    }

                    if (confirmationContainer) {
                        confirmationContainer.setAttribute('hidden', 'hidden');
                    }

                    requestScheduleInitialization(dialog, 'rrze_msm_start_analysis_schedule_initialization')
                        .then(function (initialProgress) {
                            updateScheduleInitializationProgress(dialog, initialProgress);
                            runScheduleInitializationBatch(dialog, String(initialProgress.run_id || ''));
                        })
                        .catch(function () {
                            var status = dialog.querySelector('[data-schedule-initialization-status]');
                            var close = dialog.querySelector('[data-schedule-initialization-close]');

                            if (status) {
                                status.textContent = String(dialog.getAttribute('data-failed-text') || '');
                            }

                            if (close) {
                                close.disabled = false;
                            }
                        });
                });
            }

            if (reload) {
                reload.addEventListener('click', function () {
                    window.location.reload();
                });
            }
        }(dialogs[index]));
    }
}

function initAnalysisTaskRemovalDialogs() {
    var dialogs = document.querySelectorAll('.rrze-msm-analysis-task-removal-dialog');

    Array.prototype.forEach.call(document.querySelectorAll('.rrze-msm-open-analysis-task-removal-dialog'), function (button) {
        button.addEventListener('click', function () {
            var dialog = document.getElementById(button.getAttribute('data-dialog-id') || '');
            if (dialog && typeof dialog.showModal === 'function') {
                dialog.showModal();
            }
        });
    });

    Array.prototype.forEach.call(dialogs, function (dialog) {
        var confirm = dialog.querySelector('[data-analysis-task-removal-confirm]');
        var start = dialog.querySelector('[data-analysis-task-removal-start]');
        var close = dialog.querySelector('[data-analysis-task-removal-close]');
        var reload = dialog.querySelector('[data-analysis-task-removal-reload]');
        var status = dialog.querySelector('[data-analysis-task-removal-status]');
        var progress = dialog.querySelector('[data-analysis-task-removal-progress]');
        var update = function (data) {
            dialog.querySelector('[data-analysis-task-removal-processed]').textContent = String(data.processed || 0);
            dialog.querySelector('[data-analysis-task-removal-total]').textContent = String(data.total || 0);
            dialog.querySelector('[data-analysis-task-removal-removed]').textContent = String(data.removed || 0);
            progress.removeAttribute('hidden');
            status.textContent = data.complete
                ? String(dialog.getAttribute('data-completed-text') || '')
                : String(dialog.getAttribute('data-running-text') || '');
        };
        var run = function (runId) {
            requestScheduleInitialization(dialog, 'rrze_msm_run_analysis_task_removal_batch', {run_id: runId}).then(function (data) {
                update(data);
                if (data.complete) {
                    if (reload) { reload.removeAttribute('hidden'); }
                    if (close) { close.disabled = false; }
                    return;
                }
                window.setTimeout(function () { run(runId); }, 50);
            }).catch(function () {
                status.textContent = String(dialog.getAttribute('data-failed-text') || '');
                if (close) { close.disabled = false; }
            });
        };
        if (confirm && start) {
            confirm.addEventListener('change', function () { start.disabled = !confirm.checked; });
            start.addEventListener('click', function () {
                start.disabled = true;
                if (close) { close.disabled = true; }
                requestScheduleInitialization(dialog, 'rrze_msm_start_analysis_task_removal').then(function (data) {
                    update(data);
                    run(String(data.run_id || ''));
                }).catch(function () {
                    status.textContent = String(dialog.getAttribute('data-failed-text') || '');
                    if (close) { close.disabled = false; }
                });
            });
        }
        if (reload) { reload.addEventListener('click', function () { window.location.reload(); }); }
    });
}

/* Selection of files in the storage analysis tables (moved from the page template). */
function rrzeMsmGetOrphanSelectionInputs(form, visibleOnly) {
    var inputs = [];
    var allInputs = [];
    var input = null;
    var row = null;
    var index = 0;

    if (!form) {
        return inputs;
    }

    allInputs = form.querySelectorAll('input[name="relative_paths[]"], input[name="attachment_ids[]"]');

    for (index = 0; index < allInputs.length; index++) {
        input = allInputs[index];
        row = input.closest('tr');

        if (visibleOnly && row && row.style.display === 'none') {
            continue;
        }

        inputs.push(input);
    }

    return inputs;
}

function rrzeMsmUpdateOrphanSelectionButtons(form) {
    var buttons = null;
    var selectAllCheckboxes = null;
    var inputs = [];
    var allSelected = false;
    var selectedCount = 0;
    var index = 0;
    var selectLabel = '';
    var unselectLabel = '';

    if (!form) {
        return;
    }

    buttons = form.querySelectorAll('.rrze-msm-toggle-orphan-file-selection');
    selectAllCheckboxes = form.querySelectorAll('.rrze-msm-orphan-select-all');
    inputs = rrzeMsmGetOrphanSelectionInputs(form, true);
    allSelected = inputs.length > 0;

    for (index = 0; index < inputs.length; index++) {
        if (!inputs[index].checked) {
            allSelected = false;
        } else {
            selectedCount++;
        }
    }

    for (index = 0; index < buttons.length; index++) {
        selectLabel = buttons[index].getAttribute('data-select-label') || '';
        unselectLabel = buttons[index].getAttribute('data-unselect-label') || '';
        buttons[index].textContent = allSelected ? unselectLabel : selectLabel;
        buttons[index].setAttribute('aria-pressed', allSelected ? 'true' : 'false');
    }

    for (index = 0; index < selectAllCheckboxes.length; index++) {
        selectAllCheckboxes[index].checked = allSelected;
        selectAllCheckboxes[index].indeterminate = selectedCount > 0 && !allSelected;
    }

    rrzeMsmUpdateSelectMatches(form);
}

function rrzeMsmToggleOrphanSelection(event) {
    var button = event.currentTarget;
    var form = null;
    var inputs = [];
    var shouldSelectAll = false;
    var index = 0;

    if (!button) {
        return;
    }

    form = button.closest('form');

    if (!form) {
        return;
    }

    inputs = rrzeMsmGetOrphanSelectionInputs(form, true);

    for (index = 0; index < inputs.length; index++) {
        if (!inputs[index].checked) {
            shouldSelectAll = true;
            break;
        }
    }

    for (index = 0; index < inputs.length; index++) {
        inputs[index].checked = shouldSelectAll;
    }

    rrzeMsmUpdateOrphanSelectionButtons(form);
}

function rrzeMsmHandleOrphanSelectionChange(event) {
    var input = event.currentTarget;
    var form = null;

    if (!input) {
        return;
    }

    form = input.closest('form');

    if (!form) {
        return;
    }

    rrzeMsmUpdateOrphanSelectionButtons(form);
}

function rrzeMsmHandleOrphanSelectAllChange(event) {
    var checkbox = event.currentTarget;
    var form = null;
    var inputs = [];
    var index = 0;

    if (!checkbox) {
        return;
    }

    form = checkbox.closest('form');

    if (!form) {
        return;
    }

    inputs = rrzeMsmGetOrphanSelectionInputs(form, true);

    for (index = 0; index < inputs.length; index++) {
        inputs[index].checked = checkbox.checked;
    }

    rrzeMsmUpdateOrphanSelectionButtons(form);
}

function rrzeMsmInitOrphanSelectionToggle() {
    var buttons = document.querySelectorAll('.rrze-msm-toggle-orphan-file-selection');
    var inputs = document.querySelectorAll('input[name="relative_paths[]"], input[name="attachment_ids[]"]');
    var selectAllCheckboxes = document.querySelectorAll('.rrze-msm-orphan-select-all');
    var index = 0;
    var form = null;

    for (index = 0; index < buttons.length; index++) {
        buttons[index].addEventListener('click', rrzeMsmToggleOrphanSelection);
        form = buttons[index].closest('form');

        if (form) {
            rrzeMsmUpdateOrphanSelectionButtons(form);
        }
    }

    for (index = 0; index < inputs.length; index++) {
        inputs[index].addEventListener('change', rrzeMsmHandleOrphanSelectionChange);
    }

    for (index = 0; index < selectAllCheckboxes.length; index++) {
        selectAllCheckboxes[index].addEventListener('change', rrzeMsmHandleOrphanSelectAllChange);
    }
}

/**
 * Trend charts of the dashboard (Presentation\LineChart), after the LineChart
 * of the RRZE WordPress Design System. PHP supplies scale, formatted values,
 * dates and texts as JSON in data-rrze-msm-trend-chart; this script draws the
 * SVG at the real width of the widget, so the text keeps its size, and adds
 * crosshair, tooltip, keyboard navigation and the "Chart / Table" toggle.
 * Names and values are inserted only as text. Without JavaScript the table
 * stays visible.
 */
var rrzeMsmSvgNamespace = 'http://www.w3.org/2000/svg';

function rrzeMsmSvg(name, attrs, parent) {
    var node = document.createElementNS(rrzeMsmSvgNamespace, name);
    var key;

    for (key in attrs) {
        if (Object.prototype.hasOwnProperty.call(attrs, key)) {
            node.setAttribute(key, attrs[key]);
        }
    }

    if (parent) {
        parent.appendChild(node);
    }

    return node;
}

function rrzeMsmSetSeriesColor(node, series) {
    node.classList.add('rrze-msm-trend-series');
    node.style.setProperty('--rrze-msm-series', series.color);
    node.style.setProperty('--rrze-msm-series-dark', series.dark);
}

/**
 * Date labels of the x axis. The axis is proportional to time, so values can
 * lie close together; labels are therefore chosen by their real position and
 * measured width, not by their index. The first (anchored left) and the
 * last date (anchored right) are always shown, if they fit next to each
 * other; dates in between (centred) only where they keep the gap to their
 * neighbours.
 *
 * @param {Array<{x: number, width: number}>} items position and text width per value
 * @return {Array<{index: number, anchor: string}>}
 */
function rrzeMsmTrendDateLabels(items, gap, left, right) {
    var count = items.length;
    var placed = [];
    var lastLeft = 0;
    var previousRight = 0;
    var start = 0;
    var end = 0;
    var k;

    if (count === 0) {
        return [];
    }

    if (count === 1) {
        return [{ index: 0, anchor: 'middle' }];
    }

    previousRight = items[0].x + items[0].width;
    lastLeft = items[count - 1].x - items[count - 1].width;

    // Not even first and last fit: show only the most recent date.
    if (previousRight + gap > lastLeft) {
        return [{ index: count - 1, anchor: 'end' }];
    }

    placed.push({ index: 0, anchor: 'start' });

    for (k = 1; k < count - 1; k++) {
        start = items[k].x - items[k].width / 2;
        end = items[k].x + items[k].width / 2;

        if (start >= Math.max(left, previousRight + gap) && end <= Math.min(right, lastLeft - gap)) {
            placed.push({ index: k, anchor: 'middle' });
            previousRight = end;
        }
    }

    placed.push({ index: count - 1, anchor: 'end' });

    return placed;
}

/** Line end labels from top to bottom with a minimum distance. */
function rrzeMsmSpreadLabels(labels, gap, top, bottom) {
    var k;

    labels.sort(function byY(a, b) {
        return a.y - b.y;
    });

    for (k = 1; k < labels.length; k++) {
        labels[k].y = Math.max(labels[k].y, labels[k - 1].y + gap);
    }

    if (labels.length && labels[labels.length - 1].y > bottom) {
        labels[labels.length - 1].y = bottom;

        for (k = labels.length - 2; k >= 0; k--) {
            labels[k].y = Math.min(labels[k].y, labels[k + 1].y - gap);
        }
    }

    for (k = 0; k < labels.length; k++) {
        labels[k].y = Math.max(top, labels[k].y);
    }

    return labels;
}

function rrzeMsmDrawTrendChart(host, data) {
    var layout = data.layout;
    var width = host.clientWidth;
    var plotHeight = layout.plot_height;
    var padTop = 8;
    var axisHeight = 24;
    var height = plotHeight + padTop + axisHeight;
    var points = data.points;
    var count = points.length;
    var first = points[0].time;
    var last = points[count - 1].time;
    var svg;
    var padLeft = 0;
    var padRight = 12;
    var plotWidth = 0;
    var measure;
    var endLabels = [];
    var cross;
    var dots = [];
    var plot;
    var tip;
    var current = -1;

    if (width <= 0) {
        return;
    }

    host.textContent = '';
    svg = rrzeMsmSvg('svg', { viewBox: '0 0 ' + width + ' ' + height, width: width, height: height, role: 'img', 'aria-label': data.i18n.chart }, host);

    // Measure the widest axis label and end label, so nothing is clipped.
    data.ticks.forEach(function measureTick(tick) {
        measure = rrzeMsmSvg('text', { 'class': 'rrze-msm-dv-tick' }, svg);
        measure.textContent = tick.label;
        padLeft = Math.max(padLeft, measure.getComputedTextLength());
        svg.removeChild(measure);
    });
    padLeft = Math.ceil(padLeft) + 10;

    if (data.end_labels) {
        data.series.forEach(function measureLabel(series) {
            measure = rrzeMsmSvg('text', { 'class': 'rrze-msm-dv-label' }, svg);
            measure.textContent = series.label;
            padRight = Math.max(padRight, Math.ceil(measure.getComputedTextLength()) + 20);
            svg.removeChild(measure);
        });
    }

    plotWidth = Math.max(40, width - padLeft - padRight);

    function x(index) {
        if (last <= first) {
            return padLeft + plotWidth / 2;
        }

        return padLeft + (points[index].time - first) * plotWidth / (last - first);
    }

    function y(value) {
        return padTop + plotHeight - Math.min(1, Math.max(0, value / data.max)) * plotHeight;
    }

    data.ticks.forEach(function drawTick(tick, position) {
        var label = rrzeMsmSvg('text', { x: padLeft - 8, y: y(tick.value) + 4, 'text-anchor': 'end', 'class': 'rrze-msm-dv-tick' }, svg);

        rrzeMsmSvg('line', { x1: padLeft, x2: padLeft + plotWidth, y1: y(tick.value), y2: y(tick.value), 'class': position === 0 ? 'rrze-msm-dv-baseline' : 'rrze-msm-dv-grid' }, svg);
        label.textContent = tick.label;
    });

    rrzeMsmTrendDateLabels(points.map(function measureDate(point, index) {
        var text = rrzeMsmSvg('text', { 'class': 'rrze-msm-dv-tick' }, svg);
        var size = 0;

        text.textContent = point.axis || point.date;
        size = text.getComputedTextLength();
        svg.removeChild(text);

        return { x: x(index), width: size };
    }), layout.date_gap, 0, width).forEach(function drawDate(item) {
        var label = rrzeMsmSvg('text', { x: x(item.index), y: padTop + plotHeight + 18, 'text-anchor': item.anchor, 'class': 'rrze-msm-dv-tick' }, svg);

        label.textContent = points[item.index].axis || points[item.index].date;
    });

    data.series.forEach(function drawSeries(series) {
        var group = rrzeMsmSvg('g', {}, svg);
        var path = '';
        var run = 0;
        var lastIndex = -1;

        rrzeMsmSetSeriesColor(group, series);

        points.forEach(function addPoint(point, index) {
            var value = point.values[series.key];
            var next = index + 1 < count ? points[index + 1].values[series.key] : null;
            var previous = index > 0 ? points[index - 1].values[series.key] : null;

            if (value === null || typeof value === 'undefined') {
                run = 0;
                return;
            }

            path += (run === 0 ? 'M' : 'L') + x(index).toFixed(1) + ' ' + y(value).toFixed(1) + ' ';
            run++;
            lastIndex = index;

            // A single value between two gaps has no line; show it as a point.
            if ((previous === null || typeof previous === 'undefined') && (next === null || typeof next === 'undefined')) {
                rrzeMsmSvg('circle', { cx: x(index), cy: y(value), r: 2.5, 'class': 'rrze-msm-dv-point' }, group);
            }
        });

        rrzeMsmSvg('path', { d: path.trim(), 'class': 'rrze-msm-dv-line' }, group);

        if (data.end_labels && lastIndex >= 0) {
            endLabels.push({ series: series, x: x(lastIndex) + 10, y: y(points[lastIndex].values[series.key]) + 4 });
        }
    });

    rrzeMsmSpreadLabels(endLabels, layout.label_gap, padTop + 4, padTop + plotHeight + 4).forEach(function drawEndLabel(item) {
        var label = rrzeMsmSvg('text', { x: item.x, y: item.y, 'class': 'rrze-msm-dv-label' }, svg);

        label.textContent = item.series.label;
    });

    cross = rrzeMsmSvg('line', { x1: 0, x2: 0, y1: padTop, y2: padTop + plotHeight, 'class': 'rrze-msm-dv-crosshair', visibility: 'hidden' }, svg);
    data.series.forEach(function makeDot(series) {
        var dot = rrzeMsmSvg('circle', { r: layout.dot_radius, 'class': 'rrze-msm-dv-dot', visibility: 'hidden' }, svg);

        rrzeMsmSetSeriesColor(dot, series);
        dots.push(dot);
    });
    plot = rrzeMsmSvg('rect', { x: padLeft, y: padTop, width: plotWidth, height: plotHeight, fill: 'transparent', tabindex: 0, 'class': 'rrze-msm-dv-plot', 'aria-label': data.i18n.plot }, svg);

    tip = document.createElement('div');
    tip.className = 'rrze-msm-trend-tooltip';
    tip.hidden = true;
    host.appendChild(tip);

    function show(index) {
        var title = document.createElement('p');
        var left = 0;

        current = index;
        cross.setAttribute('x1', x(index));
        cross.setAttribute('x2', x(index));
        cross.setAttribute('visibility', 'visible');
        tip.textContent = '';
        title.className = 'rrze-msm-trend-tooltip-title';
        title.textContent = points[index].date;
        tip.appendChild(title);

        data.series.forEach(function tipRow(series, position) {
            var value = points[index].values[series.key];
            var row = document.createElement('div');
            var key = document.createElement('span');
            var amount = document.createElement('span');
            var name = document.createElement('span');

            if (value === null || typeof value === 'undefined') {
                dots[position].setAttribute('visibility', 'hidden');
            } else {
                dots[position].setAttribute('cx', x(index));
                dots[position].setAttribute('cy', y(value));
                dots[position].setAttribute('visibility', 'visible');
            }

            row.className = 'rrze-msm-trend-tooltip-row';
            key.className = 'rrze-msm-trend-chart-key';
            rrzeMsmSetSeriesColor(key, series);
            amount.className = 'rrze-msm-trend-tooltip-value';
            amount.textContent = points[index].labels[series.key];
            name.className = 'rrze-msm-trend-tooltip-name';
            name.textContent = series.label;
            row.appendChild(key);
            row.appendChild(amount);
            row.appendChild(name);
            tip.appendChild(row);
        });

        tip.hidden = false;
        left = x(index) + 12;

        if (left + tip.offsetWidth > width) {
            left = Math.max(0, x(index) - 12 - tip.offsetWidth);
        }

        tip.style.left = left + 'px';
        tip.style.top = padTop + 'px';
    }

    function hide() {
        cross.setAttribute('visibility', 'hidden');
        dots.forEach(function hideDot(dot) {
            dot.setAttribute('visibility', 'hidden');
        });
        tip.hidden = true;
        current = -1;
    }

    function nearest(px) {
        var best = 0;
        var distance = Infinity;
        var k;

        for (k = 0; k < count; k++) {
            if (Math.abs(x(k) - px) < distance) {
                distance = Math.abs(x(k) - px);
                best = k;
            }
        }

        return best;
    }

    plot.addEventListener('pointermove', function onMove(event) {
        var box = svg.getBoundingClientRect();

        show(nearest((event.clientX - box.left) * width / box.width));
    });
    plot.addEventListener('pointerleave', hide);
    plot.addEventListener('focus', function onFocus() {
        show(count - 1);
    });
    plot.addEventListener('blur', hide);
    plot.addEventListener('keydown', function onKey(event) {
        if (event.key === 'ArrowRight') {
            show(Math.min(count - 1, current + 1));
            event.preventDefault();
        } else if (event.key === 'ArrowLeft') {
            show(Math.max(0, current < 0 ? count - 1 : current - 1));
            event.preventDefault();
        } else if (event.key === 'Home') {
            show(0);
            event.preventDefault();
        } else if (event.key === 'End') {
            show(count - 1);
            event.preventDefault();
        } else if (event.key === 'Escape') {
            hide();
        }
    });
}

/**
 * One CSV cell ("CSV for Excel" of the design system: semicolon separator).
 * Text cells that a spreadsheet would read as a formula get a leading
 * apostrophe; numbers stay numbers.
 */
function rrzeMsmCsvCell(value) {
    var text = '';

    if (value === null || typeof value === 'undefined') {
        return '';
    }

    if (typeof value === 'number') {
        return String(value);
    }

    text = String(value);

    if (/^[=+\-@\t\r]/.test(text)) {
        text = '\'' + text;
    }

    if (/[;"\r\n]/.test(text)) {
        text = '"' + text.replace(/"/g, '""') + '"';
    }

    return text;
}

/** Builds the CSV file of a trend chart in the browser and downloads it. */
function rrzeMsmDownloadTrendCsv(data) {
    var lines = [data.csv.headers.map(rrzeMsmCsvCell).join(';')];
    var blob;
    var url;
    var link;

    data.points.forEach(function addRow(point) {
        var row = [point.iso];

        data.series.forEach(function addCell(series) {
            row.push(point.values[series.key]);
        });
        lines.push(row.map(rrzeMsmCsvCell).join(';'));
    });

    // The BOM lets a German Excel read UTF-8 (umlauts) correctly.
    blob = new Blob(['\ufeff' + lines.join('\r\n') + '\r\n'], { type: 'text/csv;charset=utf-8' });
    url = URL.createObjectURL(blob);
    link = document.createElement('a');
    link.href = url;
    link.download = data.csv.filename;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    window.setTimeout(function release() {
        URL.revokeObjectURL(url);
    }, 1000);
}

// Pie charts (Widgets::renderPieChart()): hovering or focusing a slice
// highlights its legend row, hovering a legend row highlights its slice.
function initPieCharts() {
    var charts = document.querySelectorAll('.rrze-msm-pie');
    var i = 0;

    for (i = 0; i < charts.length; i++) {
        rrzeMsmBindPieChart(charts[i]);
    }
}

function rrzeMsmBindPieChart(chart) {
    var targets = chart.querySelectorAll('.rrze-msm-pie-slice[data-pie-index], .rrze-msm-pie-legend li[data-pie-index]');
    var i = 0;

    function setActive(index, active) {
        var elements = chart.querySelectorAll('[data-pie-index="' + index + '"]');
        var k = 0;

        for (k = 0; k < elements.length; k++) {
            elements[k].classList.toggle('is-active', active);
        }
    }

    function onEnter(event) {
        setActive(event.currentTarget.getAttribute('data-pie-index'), true);
    }

    function onLeave(event) {
        setActive(event.currentTarget.getAttribute('data-pie-index'), false);
    }

    for (i = 0; i < targets.length; i++) {
        targets[i].addEventListener('pointerenter', onEnter);
        targets[i].addEventListener('pointerleave', onLeave);

        if (targets[i].tagName.toLowerCase() !== 'li') {
            targets[i].addEventListener('focus', onEnter);
            targets[i].addEventListener('blur', onLeave);
        }
    }
}
// Stacked bars (Presentation\StackedBarChart, design system StackedBarChart):
// toggle "Chart / Table", tooltip with part, value and share on hover and
// keyboard focus of a segment, and values in segments only where they fit
// with a margin (checked again when the width changes).
function initStackedCharts() {
    var charts = document.querySelectorAll('.rrze-msm-stacked-chart');
    var i = 0;

    for (i = 0; i < charts.length; i++) {
        rrzeMsmBindStackedChart(charts[i]);
    }
}

function rrzeMsmBindStackedChart(chart) {
    var actions = chart.querySelector('.rrze-msm-trend-chart-actions');
    var plot = chart.querySelector('.rrze-msm-stacked-plot');
    var table = chart.querySelector('.rrze-msm-stacked-table');
    var legend = chart.querySelector('.rrze-msm-stacked-legend');
    var buttons = chart.querySelectorAll('[data-rrze-msm-stacked-view]');
    var parts = chart.querySelectorAll('.rrze-msm-stacked-part');
    var tip = document.createElement('div');
    var i = 0;

    if (!plot || !table) {
        return;
    }

    tip.className = 'rrze-msm-trend-tooltip';
    tip.hidden = true;
    chart.appendChild(tip);

    function fitValues() {
        var values = chart.querySelectorAll('.rrze-msm-stacked-part-value');
        var k = 0;

        for (k = 0; k < values.length; k++) {
            values[k].hidden = false;
            values[k].hidden = values[k].scrollWidth + 8 > values[k].parentNode.clientWidth;
        }
    }

    function setView(view) {
        var showTable = view === 'table';
        var k = 0;

        for (k = 0; k < buttons.length; k++) {
            buttons[k].setAttribute('aria-pressed', buttons[k].getAttribute('data-rrze-msm-stacked-view') === view ? 'true' : 'false');
        }

        plot.hidden = showTable;
        table.hidden = !showTable;

        if (legend) {
            legend.hidden = showTable;
        }

        if (!showTable) {
            fitValues();
        }
    }

    function showTip(event) {
        var part = event.currentTarget;
        var title = document.createElement('p');
        var row = document.createElement('div');
        var key = document.createElement('span');
        var value = document.createElement('span');
        var name = document.createElement('span');
        var chartBox = chart.getBoundingClientRect();
        var partBox = part.getBoundingClientRect();
        var left = 0;

        tip.textContent = '';
        title.className = 'rrze-msm-trend-tooltip-title';
        title.textContent = part.getAttribute('data-rrze-msm-tip-title') || '';
        row.className = 'rrze-msm-trend-tooltip-row';
        key.className = 'rrze-msm-segmented-key rrze-msm-trend-series';
        key.setAttribute('style', part.getAttribute('style') || '');
        key.style.flex = 'none';
        value.className = 'rrze-msm-trend-tooltip-value';
        value.textContent = (part.getAttribute('data-rrze-msm-tip-value') || '') + ' (' + (part.getAttribute('data-rrze-msm-tip-share') || '') + ')';
        name.className = 'rrze-msm-trend-tooltip-name';
        name.textContent = part.getAttribute('data-rrze-msm-tip-name') || '';
        row.appendChild(key);
        row.appendChild(value);
        row.appendChild(name);
        tip.appendChild(title);
        tip.appendChild(row);
        tip.hidden = false;
        left = partBox.left - chartBox.left + partBox.width / 2 - tip.offsetWidth / 2;
        tip.style.left = Math.max(0, Math.min(left, chart.clientWidth - tip.offsetWidth)) + 'px';
        tip.style.top = Math.max(0, partBox.top - chartBox.top - tip.offsetHeight - 6) + 'px';
    }

    function hideTip() {
        tip.hidden = true;
    }

    for (i = 0; i < buttons.length; i++) {
        buttons[i].addEventListener('click', function onToggle(event) {
            setView(event.currentTarget.getAttribute('data-rrze-msm-stacked-view'));
        });
    }

    for (i = 0; i < parts.length; i++) {
        parts[i].addEventListener('pointerenter', showTip);
        parts[i].addEventListener('pointerleave', hideTip);
        parts[i].addEventListener('focus', showTip);
        parts[i].addEventListener('blur', hideTip);
    }

    chart.addEventListener('keydown', function onKey(event) {
        if (event.key === 'Escape') {
            hideTip();
        }
    });

    if (actions) {
        actions.hidden = false;
    }

    fitValues();

    if (typeof window.ResizeObserver === 'function') {
        new window.ResizeObserver(fitValues).observe(plot);
    }
}

function initTrendCharts() {
    var charts = document.querySelectorAll('.rrze-msm-trend-chart');
    var redraws = [];
    var resizeTimer = 0;

    Array.prototype.forEach.call(charts, function initChart(chart) {
        var host = chart.querySelector('[data-rrze-msm-trend-chart]');
        var table = chart.querySelector('.rrze-msm-trend-chart-table');
        var legend = chart.querySelector('.rrze-msm-trend-chart-legend');
        var actions = chart.querySelector('.rrze-msm-trend-chart-actions');
        var toggle = chart.querySelector('.rrze-msm-toggle-group');
        var exportButton = chart.querySelector('[data-rrze-msm-trend-export]');
        var status = chart.querySelector('[data-rrze-msm-trend-status]');
        var data = null;
        var lastWidth = 0;

        if (!host || !table || !actions || !toggle) {
            return;
        }

        try {
            data = JSON.parse(host.getAttribute('data-rrze-msm-trend-chart') || '');
        } catch (error) {
            return;
        }

        if (!data || !Array.isArray(data.points) || data.points.length === 0 || !Array.isArray(data.series)) {
            return;
        }

        function redraw() {
            if (host.hidden || host.clientWidth === lastWidth) {
                return;
            }

            lastWidth = host.clientWidth;
            rrzeMsmDrawTrendChart(host, data);
        }

        function setView(view) {
            var showTable = view === 'table';

            Array.prototype.forEach.call(toggle.querySelectorAll('button'), function markButton(button) {
                button.setAttribute('aria-pressed', button.getAttribute('data-rrze-msm-trend-view') === view ? 'true' : 'false');
            });
            host.hidden = showTable;
            table.hidden = !showTable;

            if (legend) {
                legend.hidden = showTable;
            }

            redraw();
        }

        Array.prototype.forEach.call(toggle.querySelectorAll('button'), function bindButton(button) {
            button.addEventListener('click', function onToggle() {
                setView(button.getAttribute('data-rrze-msm-trend-view'));
            });
        });

        if (exportButton) {
            if (data.csv && Array.isArray(data.csv.headers)) {
                exportButton.addEventListener('click', function onExport() {
                    rrzeMsmDownloadTrendCsv(data);

                    if (status) {
                        status.textContent = '';
                        status.textContent = data.i18n.csv_done || '';
                    }
                });
            } else {
                exportButton.hidden = true;
            }
        }

        actions.hidden = false;
        setView('chart');

        // Widths change with the window and when widgets are moved or the
        // view changes; redraw() only acts on a new width.
        if (typeof window.ResizeObserver === 'function') {
            new window.ResizeObserver(redraw).observe(chart);
        } else {
            redraws.push(redraw);
        }
    });

    if (redraws.length === 0) {
        return;
    }

    window.addEventListener('resize', function onResize() {
        window.clearTimeout(resizeTimer);
        resizeTimer = window.setTimeout(function redrawAll() {
            redraws.forEach(function run(redraw) {
                redraw();
            });
        }, 150);
    });
}

function initRrzeMultisiteManager() {
    var config = getAdminConfig();
    var savedMode = '';

    if (config) {
        savedMode = getCookie(getColorModeCookieName()) || config.currentMode;

        if (savedMode !== '') {
            applyColorMode(savedMode);
        }
    }

    initWidgetControls();
    initViewSelect();
    initPluginFolderMap();
    initVisibleSiteSelection();
    initNetworkUsersPerPageSelection();
    initSortableWidgets();
    initSiteTables();
    initTrendCharts();
    initPieCharts();
    initStackedCharts();
    restoreSiteTableAnchorFocus();
    initModeToggle();
    initSiteSearch();
    initSiteMediaSearch();
    initPluginSearch();
    initThemeSearch();
    initDeleteCptModal();
    initPluginDeactivateModal();
    initSiteDeleteModal();
    initOrphanFileDeleteModal();
    rrzeMsmInitOrphanSelectionToggle();
    initPluginSitesTextToggles();
    initPluginSitesPagers();
    initReadmeToggles();
    initOptionEditForms();
    initFullDataCleanupRunner();
    initScheduleInitializationDialogs();
    initAnalysisTaskRemovalDialogs();
}

document.addEventListener('DOMContentLoaded', initRrzeMultisiteManager);

/*
 * Bulk deletion in steps (storage analysis, BulkDeleteHandler). The dialog
 * collects the selection; on submit the browser sends at most data-step-size
 * entries per request, shows the progress and can be cancelled after the
 * current step. The server re-checks every entry before deleting it.
 */
var rrzeMsmBulkDelete = {
    modal: null,
    items: [],
    kind: '',
    siteId: '',
    nonce: '',
    index: 0,
    batch: [],
    deleted: 0,
    skipped: [],
    kept: [],
    failed: 0,
    cancelled: false,
    running: false,
    finished: false
};

function rrzeMsmBulkText(name) {
    return rrzeMsmBulkDelete.modal ? (rrzeMsmBulkDelete.modal.getAttribute('data-' + name) || '') : '';
}

function rrzeMsmFillText(template, values) {
    var text = template;
    var i = 0;

    for (i = 0; i < values.length; i++) {
        text = text.replace('%' + (i + 1) + '$s', String(values[i]));
    }

    return text.replace('%s', values.length ? String(values[0]) : '');
}

function rrzeMsmSetBulkPhase(modal, running) {
    var form = modal.querySelector('form');
    var progress = modal.querySelector('#rrze-msm-bulk-delete-progress');

    if (form) {
        form.hidden = running;
    }

    if (progress) {
        progress.hidden = !running;
    }
}

function rrzeMsmPrepareBulkDelete(modal, button, checkboxes, kind) {
    var category = modal.querySelector('#rrze-msm-orphan-file-delete-category');
    var label = button.getAttribute('data-category') || '';
    var i = 0;

    rrzeMsmBulkDelete.modal = modal;
    rrzeMsmBulkDelete.items = [];
    rrzeMsmBulkDelete.kind = kind;
    rrzeMsmBulkDelete.siteId = button.getAttribute('data-site-id') || '';
    rrzeMsmBulkDelete.nonce = button.getAttribute('data-delete-nonce') || '';
    rrzeMsmBulkDelete.finished = false;

    for (i = 0; i < checkboxes.length; i++) {
        rrzeMsmBulkDelete.items.push(checkboxes[i].value || '');
    }

    modal.setAttribute('data-bulk-mode', '1');
    rrzeMsmSetBulkPhase(modal, false);

    if (category) {
        category.textContent = label !== '' ? rrzeMsmFillText(modal.getAttribute('data-category') || '', [label]) : '';
        category.hidden = label === '';
    }
}

function rrzeMsmLeaveBulkDelete(modal) {
    var category = modal.querySelector('#rrze-msm-orphan-file-delete-category');

    modal.removeAttribute('data-bulk-mode');
    rrzeMsmBulkDelete.finished = false;
    rrzeMsmSetBulkPhase(modal, false);

    if (category) {
        category.hidden = true;
    }
}

function rrzeMsmOnBulkDeleteSubmit(event) {
    var modal = getOrphanFileDeleteModal();
    var checkbox = document.querySelector('#rrze-msm-orphan-file-delete-confirm');

    if (!modal || modal.getAttribute('data-bulk-mode') !== '1') {
        return;
    }

    event.preventDefault();

    if (!checkbox || !checkbox.checked || rrzeMsmBulkDelete.running) {
        return;
    }

    rrzeMsmBulkDelete.modal = modal;
    rrzeMsmBulkDelete.index = 0;
    rrzeMsmBulkDelete.deleted = 0;
    rrzeMsmBulkDelete.skipped = [];
    rrzeMsmBulkDelete.kept = [];
    rrzeMsmBulkDelete.failed = 0;
    rrzeMsmBulkDelete.cancelled = false;
    rrzeMsmBulkDelete.running = true;
    rrzeMsmBulkDelete.finished = false;
    rrzeMsmSetBulkPhase(modal, true);
    document.querySelector('#rrze-msm-bulk-delete-cancel').hidden = false;
    document.querySelector('#rrze-msm-bulk-delete-cancel').disabled = false;
    document.querySelector('#rrze-msm-bulk-delete-done').hidden = true;
    document.querySelector('#rrze-msm-bulk-delete-skipped').hidden = true;
    rrzeMsmUpdateBulkProgress();
    document.querySelector('#rrze-msm-bulk-delete-cancel').focus();
    rrzeMsmRunBulkDeleteStep();
}

function rrzeMsmUpdateBulkProgress() {
    var bar = document.querySelector('#rrze-msm-bulk-delete-progressbar');
    var fill = bar ? bar.querySelector('.rrze-msm-progress-bar') : null;
    var status = document.querySelector('#rrze-msm-bulk-delete-status');
    var total = rrzeMsmBulkDelete.items.length;
    var done = rrzeMsmBulkDelete.index;

    if (bar) {
        bar.setAttribute('aria-valuemax', String(total));
        bar.setAttribute('aria-valuenow', String(done));
    }

    if (fill) {
        fill.style.width = (total > 0 ? Math.round(done / total * 100) : 0) + '%';
    }

    if (status) {
        status.textContent = rrzeMsmFillText(rrzeMsmBulkText('progress'), [done, total]);
    }
}

function rrzeMsmRunBulkDeleteStep() {
    var stepSize = Math.max(1, parseInt(rrzeMsmBulkText('step-size'), 10) || 25);
    var body = null;
    var i = 0;

    if (rrzeMsmBulkDelete.cancelled || rrzeMsmBulkDelete.index >= rrzeMsmBulkDelete.items.length) {
        rrzeMsmFinishBulkDelete();
        return;
    }

    rrzeMsmBulkDelete.batch = rrzeMsmBulkDelete.items.slice(rrzeMsmBulkDelete.index, rrzeMsmBulkDelete.index + stepSize);
    body = new window.FormData();
    body.append('action', rrzeMsmBulkText('bulk-action'));
    body.append('site_id', rrzeMsmBulkDelete.siteId);
    body.append('kind', rrzeMsmBulkDelete.kind);
    body.append('nonce', rrzeMsmBulkDelete.nonce);

    for (i = 0; i < rrzeMsmBulkDelete.batch.length; i++) {
        body.append('items[]', rrzeMsmBulkDelete.batch[i]);
    }

    window.fetch(rrzeMsmBulkText('ajax-url'), { method: 'POST', credentials: 'same-origin', body: body })
        .then(rrzeMsmParseBulkResponse)
        .then(rrzeMsmOnBulkStepResponse)
        .catch(rrzeMsmOnBulkStepError);
}

function rrzeMsmParseBulkResponse(response) {
    return response.json();
}

function rrzeMsmOnBulkStepResponse(json) {
    var results = json && json.success && json.data && json.data.results ? json.data.results : null;
    var deletedItems = [];
    var i = 0;

    if (!results) {
        rrzeMsmOnBulkStepError();
        return;
    }

    for (i = 0; i < results.length; i++) {
        if (results[i].deleted) {
            rrzeMsmBulkDelete.deleted++;
            deletedItems.push(String(results[i].item));
            // Image files kept next to a deleted media library entry.
            rrzeMsmBulkDelete.kept = rrzeMsmBulkDelete.kept.concat(results[i].kept || []);
        } else {
            rrzeMsmBulkDelete.skipped.push(String(results[i].item) + ': ' + String(results[i].message || ''));
        }
    }

    rrzeMsmBulkDelete.index += rrzeMsmBulkDelete.batch.length;
    rrzeMsmRemoveDeletedRows(deletedItems);
    rrzeMsmUpdateBulkProgress();
    rrzeMsmRunBulkDeleteStep();
}

/** A failed request stops the run: the following steps would most likely fail as well. */
function rrzeMsmOnBulkStepError() {
    rrzeMsmBulkDelete.failed += rrzeMsmBulkDelete.batch.length;
    rrzeMsmBulkDelete.index += rrzeMsmBulkDelete.batch.length;
    rrzeMsmBulkDelete.skipped.push(rrzeMsmBulkText('step-failed'));
    rrzeMsmBulkDelete.cancelled = true;
    rrzeMsmFinishBulkDelete();
}

function rrzeMsmRemoveDeletedRows(items) {
    var name = rrzeMsmBulkDelete.kind === 'attachment' ? 'attachment_ids[]' : 'relative_paths[]';
    var inputs = document.getElementsByName(name);
    var rows = [];
    var wrappers = [];
    var wrapper = null;
    var i = 0;

    for (i = 0; i < inputs.length; i++) {
        if (items.indexOf(inputs[i].value) !== -1 && inputs[i].closest('tr')) {
            rows.push(inputs[i].closest('tr'));
        }
    }

    for (i = 0; i < rows.length; i++) {
        wrapper = rows[i].closest('.rrze-msm-site-table-wrap');

        if (wrapper && wrappers.indexOf(wrapper) === -1) {
            wrappers.push(wrapper);
        }

        rows[i].parentNode.removeChild(rows[i]);
    }

    for (i = 0; i < wrappers.length; i++) {
        renderSiteTable(wrappers[i]);
    }
}

function rrzeMsmFinishBulkDelete() {
    var status = document.querySelector('#rrze-msm-bulk-delete-status');
    var skipped = document.querySelector('#rrze-msm-bulk-delete-skipped');
    var done = document.querySelector('#rrze-msm-bulk-delete-done');
    var list = null;
    var item = null;
    var heading = null;
    var notes = [];
    var total = rrzeMsmBulkDelete.items.length;
    var skippedCount = rrzeMsmBulkDelete.skipped.length - (rrzeMsmBulkDelete.failed > 0 ? 1 : 0);
    var i = 0;

    rrzeMsmBulkDelete.running = false;
    rrzeMsmBulkDelete.finished = true;
    document.querySelector('#rrze-msm-bulk-delete-cancel').hidden = true;

    if (status) {
        status.textContent = rrzeMsmBulkDelete.cancelled && rrzeMsmBulkDelete.index < total
            ? rrzeMsmFillText(rrzeMsmBulkText('cancelled'), [rrzeMsmBulkDelete.index, total, rrzeMsmBulkDelete.deleted, skippedCount, rrzeMsmBulkDelete.failed])
            : rrzeMsmFillText(rrzeMsmBulkText('result'), [rrzeMsmBulkDelete.deleted, skippedCount, rrzeMsmBulkDelete.failed]);
    }

    notes = rrzeMsmBulkDelete.skipped.concat(rrzeMsmBulkDelete.kept);

    if (skipped && notes.length) {
        skipped.innerHTML = '';
        heading = document.createElement('h4');
        heading.textContent = rrzeMsmBulkText('skipped-heading');
        list = document.createElement('ul');

        for (i = 0; i < notes.length; i++) {
            item = document.createElement('li');
            item.textContent = notes[i];
            list.appendChild(item);
        }

        skipped.appendChild(heading);
        skipped.appendChild(list);
        skipped.hidden = false;
    }

    if (done) {
        done.hidden = false;
        done.focus();
    }
}

function rrzeMsmCancelBulkDelete() {
    var cancel = document.querySelector('#rrze-msm-bulk-delete-cancel');

    rrzeMsmBulkDelete.cancelled = true;

    if (cancel) {
        cancel.disabled = true;
    }
}

function rrzeMsmOnBulkDeleteDone() {
    window.location.reload();
}

function rrzeMsmInitBulkDelete() {
    var modal = getOrphanFileDeleteModal();
    var form = modal ? modal.querySelector('form') : null;
    var cancel = document.querySelector('#rrze-msm-bulk-delete-cancel');
    var done = document.querySelector('#rrze-msm-bulk-delete-done');
    var buttons = document.querySelectorAll('.rrze-msm-select-all-matches');
    var i = 0;

    if (form) {
        form.addEventListener('submit', rrzeMsmOnBulkDeleteSubmit);
    }

    if (cancel) {
        cancel.addEventListener('click', rrzeMsmCancelBulkDelete);
    }

    if (done) {
        done.addEventListener('click', rrzeMsmOnBulkDeleteDone);
    }

    for (i = 0; i < buttons.length; i++) {
        buttons[i].addEventListener('click', rrzeMsmSelectAllMatches);
    }
}

/*
 * "Select all matches": all stored rows of the category are in the page, so
 * the matches of the current filter are selected in the browser. Shown once
 * every row of the current page is selected and further matches exist.
 */
function rrzeMsmGetMatchInputs(wrapper) {
    var rows = filterSiteTableRows(wrapper, getSiteTableRows(wrapper));
    var inputs = [];
    var input = null;
    var i = 0;

    for (i = 0; i < rows.length; i++) {
        input = rows[i].querySelector('input[name="relative_paths[]"], input[name="attachment_ids[]"]');

        if (input) {
            inputs.push({ input: input, visible: rows[i].style.display !== 'none' });
        }
    }

    return inputs;
}

function rrzeMsmUpdateSelectMatches(form) {
    var wrapper = form ? form.querySelector('.rrze-msm-site-table-wrap') : null;
    var bar = wrapper ? wrapper.querySelector('.rrze-msm-select-matches') : null;
    var text = bar ? bar.querySelector('.rrze-msm-select-matches-text') : null;
    var button = bar ? bar.querySelector('.rrze-msm-select-all-matches') : null;
    var matches = [];
    var visible = 0;
    var visibleChecked = 0;
    var checked = 0;
    var bytes = 0;
    var i = 0;

    if (!bar || !text || !button) {
        return;
    }

    matches = rrzeMsmGetMatchInputs(wrapper);

    for (i = 0; i < matches.length; i++) {
        bytes += Number(matches[i].input.getAttribute('data-size-bytes') || 0);
        checked += matches[i].input.checked ? 1 : 0;

        if (matches[i].visible) {
            visible++;
            visibleChecked += matches[i].input.checked ? 1 : 0;
        }
    }

    if (visible === 0 || visibleChecked < visible || matches.length <= visible) {
        bar.hidden = true;
        return;
    }

    bar.hidden = false;
    button.hidden = true;
    text.textContent = '';

    if (checked === matches.length) {
        text.textContent = rrzeMsmFillText(bar.getAttribute('data-label-selected') || '', [matches.length]);
    } else if (bar.getAttribute('data-stale') === '1') {
        text.textContent = bar.getAttribute('data-label-stale') || '';
    } else {
        button.textContent = rrzeMsmFillText(bar.getAttribute('data-label-select') || '', [matches.length, formatStorageBytes(bytes)]);
        button.hidden = false;
    }
}

function rrzeMsmSelectAllMatches(event) {
    var button = event.currentTarget;
    var wrapper = button ? button.closest('.rrze-msm-site-table-wrap') : null;
    var matches = wrapper ? rrzeMsmGetMatchInputs(wrapper) : [];
    var i = 0;

    for (i = 0; i < matches.length; i++) {
        matches[i].input.checked = true;
    }

    if (wrapper && wrapper.closest('form')) {
        rrzeMsmUpdateOrphanSelectionButtons(wrapper.closest('form'));
        wrapper.querySelector('.rrze-msm-select-matches-text').focus();
    }
}

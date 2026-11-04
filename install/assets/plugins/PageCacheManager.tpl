//<?php
/**
 * PageCacheManager
 *
 * Customize EVO cache deletion and manage cache files efficiently across documents.
 *
 * @category    plugin
 * @version     2.0RC2
 * @license     http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 * @internal    @properties &alwaysDelete_docs=Always clear cache of these Documents by id (comma separated);string; &alwaysDelete_templates=Always clear cache of these Documents by Template id (comma separated);string; &exclude_docs=Exclude Documents by id (comma separated);string; &exclude_templates=Exclude Templates by id (comma separated);string; &Debug= Enable debug messages and errors logs:;list;yes,no;no
 * @internal    @events OnDocFormRender,OnDocFormSave,OnDocFormDelete
 * @internal    @modx_category Cache Management
 * @internal    @legacy_names PageCacheManager
 * @internal    @installset base, sample
 */

$evtName = $modx->event->name;
if (!in_array($evtName, array('OnDocFormRender', 'OnDocFormSave', 'OnDocFormDelete'), true)) {
    return;
}

// Converts "1, 2,,3" into array(1, 2, 3): integers > 0 only, no empty values, no duplicates
$toIds = function ($list) {
    $ids = array_map('intval', explode(',', (string)$list));
    $ids = array_filter($ids, function ($v) { return $v > 0; });
    return array_values(array_unique($ids));
};

// Properties with defaults (a configuration saved by an older version may lack some of them)
$alwaysDelete_docs      = $toIds($alwaysDelete_docs ?? '');
$alwaysDelete_templates = $toIds($alwaysDelete_templates ?? '');
$exclude_docs           = $toIds($exclude_docs ?? '');
$exclude_templates      = $toIds($exclude_templates ?? '');
$debug_enabled          = ((string)($Debug ?? 'no') === 'yes');

$id = (int)($id ?? 0);

// Template of the current document (new document: id = 0, template passed by the event if available)
$template_id = 0;
if ($id > 0) {
    $template_id = (int)$modx->db->getValue($modx->db->select(
        'template',
        $modx->getFullTableName('site_content'),
        'id=' . $id
    ));
} elseif (isset($template) && is_numeric($template)) {
    $template_id = (int)$template;
}

$is_excluded = ($id > 0 && in_array($id, $exclude_docs, true))
    || ($template_id > 0 && in_array($template_id, $exclude_templates, true));

if ($is_excluded) {
    return;
}

// Event OnDocFormRender: unchecks "clear cache" so EVO does not empty the whole site cache
if ($evtName === 'OnDocFormRender') {
    $output  = '<script>';
    $output .= 'jQuery(document).ready(function($) {';
    $output .= '    $("input[name=\'syncsite\']").val(0);';
    $output .= '    $("input[name=\'syncsitecheck\']").prop("checked", false);';
    $output .= '});';
    $output .= '</script>';
    $modx->event->output($output);
    return;
}

// Event OnDocFormSave/OnDocFormDelete: clears cache for the current document and the ones in alwaysDelete_docs/templates
if ($id <= 0) {
    return;
}

// Documents to delete cache (including current document)
$doc_ids_to_delete = array_merge(array($id), $alwaysDelete_docs);

// Add documents associated with specified templates
if (!empty($alwaysDelete_templates)) {
    $template_docs = $modx->db->getColumn('id', $modx->db->select(
        'id',
        $modx->getFullTableName('site_content'),
        'template IN (' . implode(',', $alwaysDelete_templates) . ')'
    ));
    if (is_array($template_docs)) {
        $doc_ids_to_delete = array_merge($doc_ids_to_delete, array_map('intval', $template_docs));
    }
}

// Remove duplicates and invalid ids: clearCache() must never receive an empty value
$doc_ids_to_delete = array_values(array_unique(array_filter($doc_ids_to_delete, function ($v) { return $v > 0; })));
$additional_deleted_ids = array_values(array_diff($doc_ids_to_delete, array($id)));

// Clear cache for each document ID
foreach ($doc_ids_to_delete as $doc_id) {
    $modx->clearCache((string)$doc_id);
}

// Logging
if ($debug_enabled) {
    $modx->logEvent(0, 1, 'PageCacheManager - Cache cleared for current document ID=' . $id, 'PageCacheManager ID ' . $id);

    if (!empty($additional_deleted_ids)) {
        $modx->logEvent(0, 1, 'PageCacheManager - Additional documents cleared: ' . implode(', ', $additional_deleted_ids), 'PageCacheManager Additional documents');
    }
}

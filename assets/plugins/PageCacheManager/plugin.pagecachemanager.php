<?php
/**
 * PageCacheManager 2.0
 *
 * Customize EVO cache deletion and manage cache files efficiently across documents.
 *
 * Events: OnDocFormRender, OnDocFormSave, OnDocFormDelete
 *
 * @license http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 */

if (!defined('MODX_BASE_PATH')) {
    die('Unauthorized access.');
}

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

// Event OnDocFormSave with "clear cache" unchecked: EVO also skips the rebuild of its page index
// (assets/cache/siteCache.idx.php) and of the publishing schedule (sitePublishing.idx.php), so a new
// page, or one with a changed alias/parent, answers 404. Update only what is needed: the
// cached pages are not touched. This comes before the exclusions, which only concern cached pages.
if ($evtName === 'OnDocFormSave' && $id > 0 && isset($_POST['syncsite']) && (int)$_POST['syncsite'] === 0) {
    $doc = $modx->db->getRow($modx->db->select(
        'id, alias, parent, isfolder, alias_visible, pub_date, unpub_date',
        $modx->getFullTableName('site_content'),
        'id=' . $id
    ));

    if ($doc) {
        $listing      = is_array($modx->aliasListing) ? $modx->aliasListing : array();
        $full_listing = !empty($modx->config['full_aliaslisting']);  // no index: EVO reads the database
        $folders_only = !empty($modx->config['aliaslistingfolder']); // only folders are in the index
        $parent_id    = (int)$doc['parent'];

        if ($full_listing) {
            $rebuild_index = false;
        } elseif ((isset($mode) && $mode === 'new') || ($parent_id > 0 && empty($listing[$parent_id]['isfolder']))) {
            $rebuild_index = true;
        } elseif (isset($listing[$id])) {
            $old = $listing[$id];
            $rebuild_index = (string)$old['alias'] !== (string)($doc['alias'] !== '' ? $doc['alias'] : $id)
                || (int)$old['parent'] !== $parent_id
                || (int)$old['isfolder'] !== (int)$doc['isfolder']
                || (int)$old['alias_visible'] !== (int)$doc['alias_visible'];
        } else {
            $rebuild_index = !$folders_only || (int)$doc['isfolder'] === 1;
        }

        $now = time() + (int)$modx->config['server_offset_time'];
        $update_schedule = (int)$doc['pub_date'] > $now || (int)$doc['unpub_date'] > $now;

        if ($rebuild_index || $update_schedule) {
            include_once MODX_MANAGER_PATH . 'processors/cache_sync.class.processor.php';
            $cache_dir = MODX_BASE_PATH . $modx->getCacheFolder();
            $sync = new synccache();
            $sync->setCachepath($cache_dir);
            $sync->setReport(false);

            if ($rebuild_index) {
                $sync->buildCache($modx);
            }
            if ($update_schedule) {
                $sync->publishTimeConfig();
            }

            // Without this, OPcache could keep serving the old files
            $restrict_api = trim((string)ini_get('opcache.restrict_api'));
            if (function_exists('opcache_invalidate') && ($restrict_api === '' || stripos(MODX_MANAGER_PATH, $restrict_api) === 0)) {
                opcache_invalidate($cache_dir . 'siteCache.idx.php', true);
                opcache_invalidate($cache_dir . 'sitePublishing.idx.php', true);
            }

            if ($debug_enabled) {
                $modx->logEvent(0, 1, 'PageCacheManager - Updated without clearing cached pages: '
                    . implode(', ', array_filter(array($rebuild_index ? 'page index' : '', $update_schedule ? 'publishing schedule' : ''))), 'PageCacheManager ID ' . $id);
            }
        }
    }
}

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

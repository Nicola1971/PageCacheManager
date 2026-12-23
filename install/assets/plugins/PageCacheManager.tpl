//<?php
/**
 * PageCacheManager
 *
 * Customize EVO cache deletion and manage cache files efficiently across documents.
 *
 * @category    plugin
 * @version     2.0
 * @license     http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 * @internal    @properties &alwaysDelete_docs=Always clear cache of these Documents by id (comma separated);string; &alwaysDelete_templates=Always clear cache of these Documents by Template id (comma separated);string; &exclude_docs=Exclude Documents by id (comma separated);string; &exclude_templates=Exclude Templates by id (comma separated);string; &Debug= Enable debug messages and errors logs:;list;yes,no;no
 * @internal    @events OnDocFormRender,OnDocFormSave,OnDocFormDelete
 * @internal    @modx_category Cache Management
 * @internal    @legacy_names PageCacheManager
 * @internal    @installset base, sample
 */

require MODX_BASE_PATH . 'assets/plugins/PageCacheManager/plugin.pagecachemanager.php';

# PageCacheManager
 Customize Evolution CMS cache deletion and manage cache files efficiently across documents.

## Warning:
This version currently only works with EVO 1.4x. It will be updated for EVO 3.x in the future.

**More info and instructions**: https://www.tattoocms.it/extras/plugins/pagecachemanager.html

## Changelog

### 2.0
- Fixed: with "clear cache" unchecked by the plugin, previewing a new document returned a 404. The same happened after changing the alias or the parent of an existing document. The plugin now updates the EVO page index when needed, without clearing the cached pages of the other documents.
- Fixed: scheduled publish/unpublish dates were ignored until the next full cache clear.
- The plugin code now lives in `assets/plugins/PageCacheManager/`.

Install the zip with the Extras module; it updates the existing plugin.

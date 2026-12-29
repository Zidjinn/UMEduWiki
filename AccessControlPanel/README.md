# Access Control Panel 1.1.2

Private namespaces per group, from UMEduWiki (University of Macau). Requires MediaWiki 1.43+ (tested on 1.47) and Lockdown.

## Install
```
wfLoadExtension( 'Lockdown' );
wfLoadExtension( 'AccessControlPanel' );
```
Coming from 1.1.1: the `tw_*` tables are read as they are. On an empty wiki, load `sql/tables.sql` first.

## Changes since 1.1.1 (2026)
- Code rewritten for current MediaWiki: `extension.json`, namespaces declared through a hook, forms with CSRF tokens.
- A private page can only be transcluded from a page of the same namespace.
- Not carried over: deleting a namespace or group from the panel.

Page titles and uploaded files are not protected. MediaWiki is not designed for strict read restrictions.

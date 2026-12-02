# University of Miami Libraries — institution pack

In SubjectsPlus 4.8 everything that was specific to the University of Miami Libraries moved out of
the core into this pack: guide header types `um`, `um-new`, `chc` and `med` (with the UM site header
and footer), the UM stylesheets and print icons, the UM search box, `/subjects/profile/<name>` staff
URLs, the "UM logo means no photo" headshot rule and the LibGuides catalogue/proxy link rewriter.

**Upgrading a UM site:** enable the pack in *Admin → Plugins*, or add to `config.php`:

```php
$sp_enabled_plugins = array( 'university-of-miami' );
$guide_headers      = array( 'default', 'um', 'um-new', 'chc', 'med' );
```

Other institutions do not need this folder; it can be deleted. It also serves as a worked example of
an institution pack (see docs/PLUGIN-DEVELOPER-GUIDE.md).

<!--end maincontent div -->
</div>
<br />
<!--end wrap div -->
</div>

<?php global $AssetPath; ?>
<script src="<?php echo getControlURL(); ?>includes/js_custom.php<?php echo sp_asset_v(); ?>" type="text/javascript"></script>
<link rel="stylesheet" href="<?php echo $AssetPath; ?>js/select2/select2.css" type="text/css" media="all" />
<script type="text/javascript" src="<?php echo $AssetPath; ?>js/select2/select2.min.js"></script>

<style<?php echo function_exists( 'sp_csp_style_nonce' ) ? sp_csp_style_nonce() : ''; ?>>
    .select2-container {
        width: 65%;
        margin-right: 3%;
    }
</style>
</body>

</html>
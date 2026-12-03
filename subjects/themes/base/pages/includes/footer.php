<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Public page footer (default header type). Closes what header.php opened; the content comes from
 * Admin → Institution Settings. Scripts are external (assets/js/public/), none inline.
 */
?>
				</div><!-- /#body_inner_wrap -->
			</main>
		</div><!-- /.pure-u-1 -->
	</div><!-- /.pure-g -->
</div><!-- /.wrapper-full -->
<div id="push"></div>
<?php echo sp_site_footer( $PublicPath ); ?>
</div><!-- /#wrap -->
<script src="<?php echo htmlspecialchars( $AssetPath, ENT_QUOTES, 'UTF-8' ); ?>js/public/guide-print.js?v=<?php echo \SubjectsPlus\Core\Version::current(); ?>"></script>
<?php sp_do_action( 'public.footer_scripts' ); ?>
<?php include sp_theme_page( 'includes/track-outbound.php' ); // usage reports ?>
</body>
</html>

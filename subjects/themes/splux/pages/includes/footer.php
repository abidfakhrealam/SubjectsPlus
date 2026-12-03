<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Public page footer of the Splux theme. Closes what header.php opened and adds the Splux site
 * footer, the off-canvas menu container and the Splux scripts (splux-site-*.php).
 */
?>
				</div><!-- /#body_inner_wrap -->
			</main>
		</div><!-- /.pure-u-1 -->
	</div><!-- /.pure-g -->
</div><!-- /.wrapper-full -->
<div class="container">
	<p class="splux-powered">Powered by <a href="https://www.subjectsplus.com/" class="no-decoration default">SubjectsPlus</a></p>
</div>
<?php include sp_theme_page( 'includes/splux-site-footer.php' ); ?>
</div><!-- /.c-offcanvas-content-wrap -->
<div class="c-offcanvas is-hidden slim-nosliver" id="left">
	<div class="navbar mobile">
		<div class="offcanvas-nav d-block d-lg-none" data-set="bs"></div>
	</div>
</div>
</div><!-- /#wrap -->
<?php include sp_theme_page( 'includes/splux-site-scripts.php' ); ?>
<script src="<?php echo htmlspecialchars( $AssetPath, ENT_QUOTES, 'UTF-8' ); ?>js/public/guide-print.js?v=<?php echo \SubjectsPlus\Core\Version::current(); ?>"></script>
<?php sp_do_action( 'public.footer_scripts' ); ?>
<?php include sp_theme_page( 'includes/track-outbound.php' ); // usage reports ?>
</body>
</html>

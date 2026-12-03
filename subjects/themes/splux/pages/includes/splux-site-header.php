<?php if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // part of the Splux theme, included by its header and footer ?>
<!--CONTENT for header-->
<nav class="navbar-expand-lg site-navbar-slim-nosliver">
    <div class="container position-relative">
        <?php $sp_splux_logo = (string) \SubjectsPlus\Core\Settings::get( 'brand.logo_url', '' ); // Admin → Institution Settings ?>
        <a class="navbar-brand" href="<?php echo \SubjectsPlus\Core\Html::e( $PublicPath ); ?>">
            <?php if ( $sp_splux_logo !== '' ) : ?><img src="<?php echo \SubjectsPlus\Core\Html::e( $sp_splux_logo ); ?>" alt="<?php echo \SubjectsPlus\Core\Html::e( sp_site_name() ); ?>" class="d-inline-block d-lg-block">
            <?php else : ?><span class="splux-site-name"><?php echo \SubjectsPlus\Core\Html::e( sp_site_name() ); ?></span><?php endif; ?>
        </a>
        <button class="navbar-toggler js-sidebar-toggler d-block d-lg-none" data-button-options='{"modifiers":"left","wrapText":false}' aria-label="Toggle sidebar">
            <div class="nav-icon">
                <span></span>
                <span></span>
                <span></span>
                <span></span>
                <span></span>
                <span></span>
            </div>
        </button>
    </div>

    <div class="container">
        <div class="collapse navbar-collapse" id="siteNavigation" data-set="bs">
            <ul class="navbar-nav site-nav js-append-around">
                <li class="nav-item">
                    <a class="nav-link no-decoration" href="<?php echo \SubjectsPlus\Core\Html::e( $PublicPath ); ?>">Home</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link no-decoration" href="<?php echo \SubjectsPlus\Core\Html::e( $PublicPath ); ?>">Guides</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link no-decoration" href="<?php echo \SubjectsPlus\Core\Html::e( $PublicPath ); ?>databases.php">Databases</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link no-decoration" href="<?php echo \SubjectsPlus\Core\Html::e( $PublicPath ); ?>staff.php">Staff List</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link no-decoration" href="<?php echo \SubjectsPlus\Core\Html::e( $PublicPath ); ?>faq.php">FAQs</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link no-decoration" href="<?php echo \SubjectsPlus\Core\Html::e( $PublicPath ); ?>talkback.php">Talkback</a>
                </li>
            </ul>
        </div>
    </div>
</nav>
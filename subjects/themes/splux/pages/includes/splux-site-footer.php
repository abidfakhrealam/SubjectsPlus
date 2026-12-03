<?php if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // part of the Splux theme, included by its header and footer ?>
<footer>
    <div class="container">
        <div class="row no-gutters">
            <div class="col-lg-6">
                <p><?php echo \SubjectsPlus\Core\Html::e( sp_site_name() ); ?></p>
            </div>
            <div class="col-lg-6">
                <div class="supplemental">
                    <p>&copy; <?php echo date( 'Y' ); ?> <?php echo \SubjectsPlus\Core\Html::e( (string) \SubjectsPlus\Core\Settings::get( 'institution.name', '' ) ); ?></p>
                </div>
            </div>
        </div>
    </div>
</footer>
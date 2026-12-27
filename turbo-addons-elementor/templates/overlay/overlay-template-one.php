<?php
    if ( ! defined( 'ABSPATH' ) ) {
        exit;
    }
?>
<div class="trad-image-overlay-template-one-container <?php echo esc_attr( $settings['trad_overlay_animation_effect'] ); ?>">  
    <div class="trad-image-overlay-template-one-text">

    <?php if ( 'yes' === $settings['show_overlay_title'] ) : ?>
        <h4 class="trad-image-overlay-template-one-text-title <?php echo esc_attr( $dynamic_class_default_title ); ?>">
            <?php echo esc_html( sanitize_text_field( $settings['trad_overlay_image_title'] ) ); ?>
        </h4>
    <?php endif; ?>

    <?php if ( 'yes' === $settings['show_overlay_text'] ) : ?>
        <p class="trad-image-overlay-text-area <?php echo esc_attr( $dynamic_class_default_paragraph ); ?>">
            <?php echo esc_html( sanitize_text_field( $settings['trad_overlay_image_text_area'] ) ); ?>
        </p>
    <?php endif; ?>

    <?php if ( 'yes' === $settings['show_overlay_icons'] && ! empty( $settings['icon_list'] ) ) : ?>
        <div class="trad-image-overlay-template-one-social-icons <?php echo esc_attr( $dynamic_class_default_icons ); ?>">
            <?php foreach ( $settings['icon_list'] as $trad_index => $trad_item ) :
                $trad_repeater_setting_key = $this->get_repeater_setting_key( 'icon', 'icon_list', $trad_index );
                $trad_icon_color_style = ! empty( $trad_item['icon_color'] ) ? 'fill: ' . esc_attr( $trad_item['icon_color'] ) . ';' : '';
            ?>
                <div class="elementor-icon trad-social-icon">
                    <?php if ( ! empty( $trad_item['icon']['value'] ) ) :
                        $trad_icon_link = $trad_item['icon_link']['url'] ?? '';
                        $trad_icon_target = ! empty( $trad_item['icon_link']['is_external'] );
                        $trad_icon_nofollow = ! empty( $trad_item['icon_link']['nofollow'] );
                    ?>
                        <a href="<?php echo esc_url( $trad_icon_link ); ?>"<?php echo $trad_icon_target ? ' target="_blank"' : ''; ?><?php echo $trad_icon_nofollow ? ' rel="nofollow"' : ''; ?>>
                            <?php
                            \Elementor\Icons_Manager::render_icon(
                                $trad_item['icon'],
                                [
                                    'aria-hidden'   => 'true',
                                    'style'         => $trad_icon_color_style,
                                    'data-setting'  => $trad_repeater_setting_key,
                                ]
                            );
                            ?>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ( 'yes' === $settings['show_overlay_button'] ) : 
    $trad_button_url    = ! empty( $settings['trad_overlay_image_button_link']['url'] ) ? esc_url( $settings['trad_overlay_image_button_link']['url'] ) : '#';
    $trad_button_target = ! empty( $settings['trad_overlay_image_button_link']['is_external'] );
    $trad_button_rel    = ! empty( $settings['trad_overlay_image_button_link']['nofollow'] );
    ?>
        <a class="trad-image-overlay-template-two-text-link <?php echo esc_attr( $dynamic_class_default_button ); ?>"
        href="<?php echo esc_url( $trad_button_url) ; ?>"<?php echo $trad_button_target ? ' target="_blank"' : ''; ?><?php echo $trad_button_rel ? ' rel="nofollow"' : ''; ?>>
            <?php echo esc_html( sanitize_text_field( $settings['trad_overlay_image_button_text'] ) ); ?>
        </a>
    <?php endif; ?>
</div>

</div>


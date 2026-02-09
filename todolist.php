<?php
/**
 * Plugin Name: Todo List
 * Description: A simple Todo List plugin using Custom Post Types with a beautiful UI.
 * Version: 1.1
 * Author: Antigravity
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Todo_List_Plugin {

    public function __construct() {
        add_action( 'init', array( $this, 'register_cpt' ) );
        add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
        add_action( 'save_post', array( $this, 'save_meta' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_scripts' ) );
        add_shortcode( 'todo_list', array( $this, 'render_shortcode' ) );
    }

    /**
     * Enqueue Admin Scripts for Color Picker
     */
    public function admin_scripts( $hook ) {
        if ( 'post.php' === $hook || 'post-new.php' === $hook ) {
            wp_enqueue_style( 'wp-color-picker' );
            wp_enqueue_script( 'todo-admin-script', false, array( 'wp-color-picker' ), false, true );
            wp_add_inline_script( 'todo-admin-script', 'jQuery(document).ready(function($){ $(".todo-color-field").wpColorPicker(); });' );
        }
    }

    /**
     * Register Custom Post Type 'todo_item'
     */
    public function register_cpt() {
        $labels = array(
            'name'                  => _x( 'Todo Items', 'Post Type General Name', 'text_domain' ),
            'singular_name'         => _x( 'Todo Item', 'Post Type Singular Name', 'text_domain' ),
            'menu_name'             => __( 'Todo List', 'text_domain' ),
            'name_admin_bar'        => __( 'Todo Item', 'text_domain' ),
            'add_new'               => __( 'Add New Task', 'text_domain' ),
            'add_new_item'          => __( 'Add New Todo Task', 'text_domain' ),
            'edit_item'             => __( 'Edit Task', 'text_domain' ),
        );
        $args = array(
            'label'                 => __( 'Todo Item', 'text_domain' ),
            'labels'                => $labels,
            'supports'              => array( 'title', 'editor', 'author' ),
            'hierarchical'          => false,
            'public'                => false,
            'show_ui'               => true,
            'show_in_menu'          => true,
            'menu_position'         => 5,
            'show_in_admin_bar'     => true,
            'show_in_nav_menus'     => true,
            'can_export'            => true,
            'has_archive'           => false,
            'exclude_from_search'   => true,
            'publicly_queryable'    => false,
            'menu_icon'             => 'dashicons-saved',
            'capability_type'       => 'post',
        );
        register_post_type( 'todo_item', $args );
    }

    /**
     * Add Meta Boxes
     */
    public function add_meta_boxes() {
        add_meta_box(
            'todo_details_box',
            'Task Details',
            array( $this, 'render_meta_box' ),
            'todo_item',
            'normal',
            'high'
        );
    }

    /**
     * Render Meta Box Content
     */
    public function render_meta_box( $post ) {
        wp_nonce_field( 'todo_save_meta_box_data', 'todo_meta_box_nonce' );
        
        $status = get_post_meta( $post->ID, '_todo_status', true );
        $color = get_post_meta( $post->ID, '_todo_color', true );
        
        if ( empty( $color ) ) $color = '#ffffff'; // Default white
        
        $statuses = array( 'pending', 'done', 'paused' );
        ?>
        <div style="display: flex; gap: 20px;">
            <div style="flex: 1;">
                <p>
                    <label for="todo_status" style="font-weight:bold; display:block; margin-bottom:5px;">Status</label>
                    <select name="todo_status" id="todo_status" class="widefat">
                        <?php foreach ( $statuses as $s ) : ?>
                            <option value="<?php echo esc_attr( $s ); ?>" <?php selected( $status, $s ); ?>>
                                <?php echo ucfirst( $s ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </p>
            </div>
            <div style="flex: 1;">
                <p>
                    <label for="todo_color" style="font-weight:bold; display:block; margin-bottom:5px;">Card Color</label>
                    <input type="text" name="todo_color" id="todo_color" value="<?php echo esc_attr( $color ); ?>" class="todo-color-field" data-default-color="#ffffff" />
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Save Meta Box Data
     */
    public function save_meta( $post_id ) {
        if ( ! isset( $_POST['todo_meta_box_nonce'] ) ) {
            return;
        }
        if ( ! wp_verify_nonce( $_POST['todo_meta_box_nonce'], 'todo_save_meta_box_data' ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }
        
        // Save Status
        if ( isset( $_POST['todo_status'] ) ) {
            update_post_meta( $post_id, '_todo_status', sanitize_text_field( $_POST['todo_status'] ) );
        }
        
        // Save Color
        if ( isset( $_POST['todo_color'] ) ) {
            update_post_meta( $post_id, '_todo_color', sanitize_hex_color( $_POST['todo_color'] ) );
        }
    }

    /**
     * Helper to determine text contrast color (black or white)
     */
    private function get_contrast_color($hex_color) {
        $hex = str_replace('#', '', $hex_color);
        if(strlen($hex) == 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $brightness = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
        return ($brightness > 155) ? '#333333' : '#ffffff';
    }

    /**
     * Render Shortcode [todo_list]
     */
    public function render_shortcode( $atts ) {
        if ( ! is_user_logged_in() ) {
            return '<div class="todo-login-message">Please <a href="'.wp_login_url().'">log in</a> to see your todo list.</div>';
        }

        $user_id = get_current_user_id();
        $args = array(
            'post_type'      => 'todo_item',
            'post_status'    => 'publish',
            'author'         => $user_id,
            'posts_per_page' => -1,
            'orderby'        => 'date',
            'order'          => 'DESC'
        );

        $query = new WP_Query( $args );
        
        ob_start();
        ?>
        <div class="todo-container">
            <h2 class="todo-main-title">My Tasks</h2>
            
            <?php if ( $query->have_posts() ) : ?>
                <div class="todo-grid-layout">
                    <?php while ( $query->have_posts() ) : $query->the_post(); 
                        $status = get_post_meta( get_the_ID(), '_todo_status', true );
                        $bg_color = get_post_meta( get_the_ID(), '_todo_color', true );
                        if(empty($bg_color)) $bg_color = '#ffffff';
                        
                        $text_color = $this->get_contrast_color($bg_color);
                        // Make status badge slightly transparent version of text color
                        $badge_bg = ($text_color === '#ffffff') ? 'rgba(255,255,255,0.2)' : 'rgba(0,0,0,0.1)';
                    ?>
                        <div class="todo-card-item" style="background-color: <?php echo esc_attr($bg_color); ?>; color: <?php echo esc_attr($text_color); ?>;">
                            <div class="todo-card-top">
                                <span class="todo-card-status" style="background: <?php echo $badge_bg; ?>;">
                                    <?php echo ucfirst( $status ? $status : 'Pending' ); ?>
                                </span>
                                <span class="todo-card-date" style="opacity: 0.7;">
                                    <?php echo get_the_date('M j'); ?>
                                </span>
                            </div>
                            
                            <h3 class="todo-card-title"><?php the_title(); ?></h3>
                            
                            <div class="todo-card-description">
                                <?php the_content(); ?>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            <?php else : ?>
                <div class="todo-no-items">
                    <h3>No tasks found</h3>
                    <p>Go ahead and add your first task!</p>
                </div>
            <?php endif; ?>
            <?php wp_reset_postdata(); ?>
        </div>

        <style>
            /* Container */
            .todo-container {
                max-width: 1000px;
                margin: 40px auto;
                font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
                padding: 0 20px;
            }

            /* Title */
            .todo-main-title {
                text-align: center;
                font-size: 2.5rem;
                font-weight: 700;
                color: #2c3e50;
                margin-bottom: 40px;
                letter-spacing: -1px;
            }

            /* Grid Layout */
            .todo-grid-layout {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
                gap: 24px;
            }

            /* Card */
            .todo-card-item {
                border-radius: 12px;
                padding: 24px;
                box-shadow: 0 4px 6px rgba(0,0,0,0.05), 0 1px 3px rgba(0,0,0,0.1);
                transition: transform 0.2s ease, box-shadow 0.2s ease;
                display: flex;
                flex-direction: column;
                position: relative;
                border: 1px solid rgba(0,0,0,0.05);
            }

            .todo-card-item:hover {
                transform: translateY(-4px);
                box-shadow: 0 10px 15px rgba(0,0,0,0.1), 0 4px 6px rgba(0,0,0,0.05);
            }

            /* Card Top Row */
            .todo-card-top {
                display: flex;
                justify-content: space-between;
                align-items: center;
                margin-bottom: 16px;
                font-size: 0.85rem;
                font-weight: 600;
            }

            .todo-card-status {
                padding: 4px 12px;
                border-radius: 20px;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                font-size: 0.7rem;
            }

            /* Content */
            .todo-card-title {
                margin: 0 0 12px 0;
                font-size: 1.4rem;
                line-height: 1.3;
                font-weight: 700;
                color: inherit; /* Inherit from parent logic */
            }

            .todo-card-description {
                font-size: 0.95rem;
                line-height: 1.6;
                opacity: 0.9;
                flex-grow: 1;
            }
            
            .todo-card-description p {
                margin-bottom: 0.5em;
            }
            .todo-card-description p:last-child {
                margin-bottom: 0;
            }

            /* Empty State */
            .todo-no-items {
                text-align: center;
                padding: 60px 20px;
                background: #f8f9fa;
                border-radius: 12px;
                border: 2px dashed #dee2e6;
                color: #6c757d;
            }
            .todo-no-items h3 {
                margin-top: 0;
                color: #495057;
            }

            /* Login Message */
            .todo-login-message {
                text-align: center;
                margin: 40px auto;
                padding: 20px;
                background: #e9ecef;
                border-radius: 8px;
                color: #495057;
                max-width: 600px;
            }
        </style>
        <?php
        return ob_get_clean();
    }
}

new Todo_List_Plugin();

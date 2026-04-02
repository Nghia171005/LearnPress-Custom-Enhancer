<?php
/**
 * Plugin Name: LearnPress Course Customizations
 * Description: Notification bar, shortcode thống kê khóa học và custom style cho LearnPress.
 * Version: 1.0.0
 * Author: Your Name
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LP_Course_Customizations {

	public function __construct() {
		add_action( 'wp_body_open', array( $this, 'render_notification_bar' ) );
		add_shortcode( 'lp_course_info', array( $this, 'course_info_shortcode' ) );
		add_action( 'wp_head', array( $this, 'inject_custom_css' ) );
	}

	/**
	 * Yêu cầu 1: Notification Bar
	 */
	public function render_notification_bar() {
		// Chỉ hiển thị trên trang single course của LearnPress
		if ( ! function_exists( 'learn_press_is_courses' ) && get_post_type() !== 'lp_course' ) {
			return;
		}

		if ( get_post_type() !== 'lp_course' ) {
			return;
		}

		$message = '';

		if ( is_user_logged_in() ) {
			$current_user = wp_get_current_user();
			$user_name    = ! empty( $current_user->display_name ) ? $current_user->display_name : $current_user->user_login;

			$message = sprintf(
				'Chào %s, bạn đã sẵn sàng bắt đầu bài học hôm nay chưa?',
				esc_html( $user_name )
			);
		} else {
			$message = 'Đăng nhập để lưu tiến độ học tập!';
		}

		echo '<div class="lp-top-notification-bar">';
		echo esc_html( $message );
		echo '</div>';
	}

	/**
	 * Yêu cầu 2: Shortcode [lp_course_info id="xxx"]
	 */
	public function course_info_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'lp_course_info'
		);

		$course_id = absint( $atts['id'] );

		if ( ! $course_id ) {
			return '<div class="lp-course-info-box">Thiếu ID khóa học.</div>';
		}

		if ( get_post_type( $course_id ) !== 'lp_course' ) {
			return '<div class="lp-course-info-box">ID không phải khóa học LearnPress hợp lệ.</div>';
		}

		$lesson_count = 0;
		$duration     = '';
		$user_status  = 'Chưa đăng nhập';

		// Lấy object course LearnPress nếu có
		$course = function_exists( 'learn_press_get_course' ) ? learn_press_get_course( $course_id ) : false;

		/**
		 * 1) Số lượng bài học
		 * Ưu tiên lấy từ object LearnPress, fallback sang curriculum meta / query post type.
		 */
		if ( $course && method_exists( $course, 'get_items' ) ) {
			$items = $course->get_items();
			if ( ! empty( $items ) && is_array( $items ) ) {
				foreach ( $items as $item ) {
					$item_id = 0;

					if ( is_object( $item ) ) {
						if ( method_exists( $item, 'get_id' ) ) {
							$item_id = (int) $item->get_id();
						} elseif ( isset( $item->ID ) ) {
							$item_id = (int) $item->ID;
						}
					} elseif ( is_numeric( $item ) ) {
						$item_id = (int) $item;
					}

					if ( $item_id && get_post_type( $item_id ) === 'lp_lesson' ) {
						$lesson_count++;
					}
				}
			}
		}

		// fallback nếu chưa lấy được
		if ( 0 === $lesson_count ) {
			$curriculum = get_post_meta( $course_id, '_lp_curriculum', true );

			if ( ! empty( $curriculum ) && is_array( $curriculum ) ) {
				foreach ( $curriculum as $section ) {
					if ( ! empty( $section['items'] ) && is_array( $section['items'] ) ) {
						foreach ( $section['items'] as $item_id ) {
							if ( get_post_type( $item_id ) === 'lp_lesson' ) {
								$lesson_count++;
							}
						}
					}
				}
			}
		}

		// fallback cuối cùng: query lesson có parent là course (nếu site đang dùng cấu trúc đó)
		if ( 0 === $lesson_count ) {
			$lessons = get_posts(
				array(
					'post_type'      => 'lp_lesson',
					'posts_per_page' => -1,
					'post_status'    => array( 'publish', 'draft', 'private' ),
					'post_parent'    => $course_id,
					'fields'         => 'ids',
				)
			);

			$lesson_count = is_array( $lessons ) ? count( $lessons ) : 0;
		}

		/**
		 * 2) Tổng thời gian dự kiến
		 */
		if ( $course && method_exists( $course, 'get_duration' ) ) {
			$duration = $course->get_duration();
		}

		if ( empty( $duration ) ) {
			$duration = get_post_meta( $course_id, '_lp_duration', true );
		}

		if ( empty( $duration ) ) {
			$duration = 'Chưa cập nhật';
		}

		/**
		 * 3) Trạng thái người dùng hiện tại với khóa học
		 */
		if ( is_user_logged_in() ) {
			$current_user_id = get_current_user_id();
			$user_status     = 'Chưa đăng ký';

			if ( function_exists( 'learn_press_get_user' ) ) {
				$lp_user = learn_press_get_user( $current_user_id );

				if ( $lp_user ) {
					// Đã hoàn thành
					if ( method_exists( $lp_user, 'has_finished_course' ) && $lp_user->has_finished_course( $course_id ) ) {
						$user_status = 'Đã hoàn thành';
					}
					// Đã đăng ký
					elseif ( method_exists( $lp_user, 'has_enrolled_course' ) && $lp_user->has_enrolled_course( $course_id ) ) {
						$user_status = 'Đã đăng ký';
					}
					// Fallback theo course data/status nếu site dùng bản LearnPress khác
					elseif ( method_exists( $lp_user, 'get_course_status' ) ) {
						$status = $lp_user->get_course_status( $course_id );

						if ( in_array( $status, array( 'finished', 'completed' ), true ) ) {
							$user_status = 'Đã hoàn thành';
						} elseif ( in_array( $status, array( 'enrolled', 'in-progress', 'passed', 'learning' ), true ) ) {
							$user_status = 'Đã đăng ký';
						}
					}
				}
			}
		}

		ob_start();
		?>
		<div class="lp-course-info-box">
			<div class="lp-course-info-row"><strong>Số lượng bài học:</strong> <?php echo esc_html( $lesson_count ); ?></div>
			<div class="lp-course-info-row"><strong>Tổng thời gian:</strong> <?php echo esc_html( $duration ); ?></div>
			<div class="lp-course-info-row"><strong>Trạng thái của bạn:</strong> <?php echo esc_html( $user_status ); ?></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Yêu cầu 3: Custom CSS
	 */
	public function inject_custom_css() {
		?>
		<style id="lp-course-customizations-css">
			/* Notification Bar */
			.lp-top-notification-bar{
				position: sticky;
				top: 0;
				z-index: 9999;
				background: linear-gradient(90deg, #ff8a00, #ff6a00);
				color: #fff;
				text-align: center;
				padding: 10px 16px;
				font-size: 14px;
				font-weight: 600;
				box-shadow: 0 2px 8px rgba(0,0,0,.08);
			}

			/* Shortcode box */
			.lp-course-info-box{
				border: 1px solid #eee;
				border-radius: 12px;
				padding: 16px;
				background: #fffaf5;
				box-shadow: 0 4px 16px rgba(0,0,0,.04);
			}
			.lp-course-info-row + .lp-course-info-row{
				margin-top: 8px;
			}

			/* LearnPress buttons: Enroll + Finish Course */
			.learn-press-course-buttons .lp-button,
			.learnpress .lp-button,
			button[name="enroll-course"],
			button[name="finish-course"],
			.lp-enroll-btn,
			.lp-finish-course-btn,
			.course-btn.enroll,
			.course-btn.finish-course {
				background: #ff7a00 !important;
				border-color: #ff7a00 !important;
				color: #ffffff !important;
				border-radius: 8px;
				transition: all .2s ease;
			}

			.learn-press-course-buttons .lp-button:hover,
			.learnpress .lp-button:hover,
			button[name="enroll-course"]:hover,
			button[name="finish-course"]:hover,
			.lp-enroll-btn:hover,
			.lp-finish-course-btn:hover,
			.course-btn.enroll:hover,
			.course-btn.finish-course:hover {
				background: #e86900 !important;
				border-color: #e86900 !important;
				color: #ffffff !important;
			}
		</style>
		<?php
	}
}

new LP_Course_Customizations();
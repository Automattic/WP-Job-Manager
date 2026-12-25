<?php
/**
 * File containing the class WP_Job_Manager_Form_Submit_Job.
 *
 * @package wp-job-manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the editing of Job Listings from the public facing frontend (from within `[submit_job_form]` shortcode).
 *
 * @extends WP_Job_Manager_Form
 * @since 1.0.0
 */
class WP_Job_Manager_Form_Submit_Job extends WP_Job_Manager_Form {

	/**
	 * Meta key storing the content hash of an attachment created from a frontend
	 * upload, used to reuse the uploader's existing identical attachment instead
	 * of creating a duplicate on every submission.
	 *
	 * @since 2.4.6
	 *
	 * @var string
	 */
	const ATTACHMENT_HASH_META_KEY = '_wpjm_attachment_hash';

	/**
	 * Form name.
	 *
	 * @var string
	 */
	public $form_name = 'submit-job';

	/**
	 * Job listing ID.
	 *
	 * @access protected
	 * @var int
	 */
	protected $job_id;

	/**
	 * Preview job (unused)
	 *
	 * @access protected
	 * @var string
	 */
	protected $preview_job;

	/**
	 * Stores static instance of class.
	 *
	 * @access protected
	 * @var WP_Job_Manager_Form_Submit_Job The single instance of the class
	 */
	protected static $instance = null;

	/**
	 * Resume edit session key.
	 *
	 * @var mixed
	 */
	private $resume_edit;

	/**
	 * Returns static instance of class.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'wp', [ $this, 'process' ] );
		add_action( 'submit_job_form_start', [ $this, 'output_submit_form_nonce_field' ] );
		add_action( 'preview_job_form_start', [ $this, 'output_preview_form_nonce_field' ] );
		add_action( 'job_manager_job_submitted', [ $this, 'track_job_submission' ] );

		// Listing renewal support.
		WP_Job_Manager_Helper_Renewals::instance( $this );

		// Recaptcha support. Validated before the posted fields are read, since reading the
		// fields writes any uploaded files; covers normal submissions and draft saves alike.
		WP_Job_Manager\WP_Job_Manager_Recaptcha::instance()->maybe_enable_recaptcha(
			'job_manager_enable_recaptcha_job_submission',
			[ 'submit_job_form_end' ],
			[ 'submit_job_form_validate_request' ]
		);

		if ( $this->use_agreement_checkbox() ) {
			add_action( 'submit_job_form_end', [ $this, 'display_agreement_checkbox_field' ] );
			// Also before the fields are read; draft saves skip it, as they always have.
			add_filter( 'submit_job_form_validate_request', [ $this, 'validate_agreement_checkbox' ], 10, 2 );
		}

		$this->steps = (array) apply_filters(
			'submit_job_steps',
			[
				'submit'  => [
					'name'     => __( 'Submit Details', 'wp-job-manager' ),
					'view'     => [ $this, 'submit' ],
					'handler'  => [ $this, 'submit_handler' ],
					'priority' => 10,
				],
				'preview' => [
					'name'     => __( 'Preview', 'wp-job-manager' ),
					'view'     => [ $this, 'preview' ],
					'handler'  => [ $this, 'preview_handler' ],
					'priority' => 20,
				],
				'done'    => [
					'name'     => __( 'Done', 'wp-job-manager' ),
					'before'   => [ $this, 'done_before' ],
					'view'     => [ $this, 'done' ],
					'priority' => 30,
				],
			]
		);

		uasort( $this->steps, [ $this, 'sort_by_priority' ] );

		// phpcs:disable WordPress.Security.NonceVerification.Missing,  WordPress.Security.NonceVerification.Recommended -- Check happens later when possible. Input is used safely.
		// Get step/job.
		if ( isset( $_POST['step'] ) ) {
			$this->step = is_numeric( $_POST['step'] ) ? max( absint( $_POST['step'] ), 0 ) : array_search( sanitize_text_field( $_POST['step'] ), array_keys( $this->steps ), true );
		} elseif ( ! empty( $_GET['step'] ) ) {
			$this->step = is_numeric( $_GET['step'] ) ? max( absint( $_GET['step'] ), 0 ) : array_search( sanitize_text_field( $_GET['step'] ), array_keys( $this->steps ), true );
		}

		$this->job_id = ! empty( $_GET['job_id'] ) ? absint( $_GET['job_id'] ) : 0;
		if ( 0 === $this->job_id ) {
			$this->job_id = ! empty( $_POST['job_id'] ) ? absint( $_POST['job_id'] ) : 0;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing,  WordPress.Security.NonceVerification.Recommended

		if ( ! job_manager_user_can_edit_job( $this->job_id ) ) {
			$this->job_id = 0;
		}

		// Allow resuming from cookie.
		$this->resume_edit = false;
		if (
			! $this->is_new_submission_request()
			&& (
				'before' === get_option( 'job_manager_paid_listings_flow' )
				|| ! $this->job_id
			)
			&& ! empty( $_COOKIE[ WP_Job_Manager::SUBMITTING_JOB_ID_COOKIE ] )
			&& ! empty( $_COOKIE[ WP_Job_Manager::SUBMITTING_JOB_KEY_COOKIE ] )
			&& empty( $this->job_id )
		) {
			$job = WP_Job_Manager::get_resumable_job_from_cookies();

			if ( $job && $this->visitor_can_resume_job( $job ) ) {
				$this->job_id      = $job->ID;
				$this->resume_edit = get_post_meta( $job->ID, '_submitting_key', true );
			}
		}

		// Load job details.
		if ( $this->job_id ) {
			$job_status = get_post_status( $this->job_id );
			if ( 'expired' === $job_status || WP_Job_Manager_Helper_Renewals::job_can_be_renewed( $this->job_id ) ) {
				if ( ! job_manager_user_can_edit_job( $this->job_id ) ) {
					$this->job_id = 0;
					$this->step   = 0;
				}
			} elseif ( ! in_array( $job_status, apply_filters( 'job_manager_valid_submit_job_statuses', [ 'preview', 'draft' ] ), true ) ) {
				$this->job_id = 0;
				$this->step   = 0;
			}
		}
	}

	/**
	 * Checks whether the current visitor can resume a job listing. A guest-authored
	 * draft has no owner, so holding the submitting key is the only credential.
	 *
	 * @param WP_Post $job Job listing post, already validated by
	 *                     WP_Job_Manager::get_resumable_job_from_cookies().
	 * @return bool
	 */
	private function visitor_can_resume_job( $job ) {
		if ( ! $job instanceof WP_Post ) {
			return false;
		}

		return 0 === (int) $job->post_author || job_manager_user_can_edit_job( $job->ID );
	}

	/**
	 * Gets the submitted job ID.
	 *
	 * @return int
	 */
	public function get_job_id() {
		return absint( $this->job_id );
	}

	/**
	 * Initializes the fields used in the form.
	 */
	public function init_fields() {
		// ponytail: cache keyed on the active form id so two `[submit_job_form form_id="…"]`
		// blocks on one page each rebuild (filtered for their own form id) instead of both
		// returning the first set. Same form id within a request stays cached — cheap path.
		$cache_key = $this->current_form_id;
		if ( $this->fields && $this->fields_cache_key === $cache_key ) {
			return;
		}

		$allowed_application_method = get_option( 'job_manager_allowed_application_method', '' );
		switch ( $allowed_application_method ) {
			case 'email':
				$application_method_label       = __( 'Application email', 'wp-job-manager' );
				$application_method_placeholder = __( 'you@example.com', 'wp-job-manager' );
				$application_method_sanitizer   = 'email';
				break;
			case 'url':
				$application_method_label       = __( 'Application URL', 'wp-job-manager' );
				$application_method_placeholder = __( 'https://', 'wp-job-manager' );
				$application_method_sanitizer   = 'url';
				break;
			default:
				$application_method_label       = __( 'Application email/URL', 'wp-job-manager' );
				$application_method_placeholder = __( 'Enter an email address or website URL', 'wp-job-manager' );
				$application_method_sanitizer   = 'url_or_email';
				break;
		}

		if ( job_manager_multi_job_type() ) {
			$job_type = 'term-multiselect';
		} else {
			$job_type = 'term-select';
		}

		$default_salary_currency     = get_option( 'job_manager_default_salary_currency' );
		$salary_currency_placeholder = $default_salary_currency ?: __( 'e.g. USD', 'wp-job-manager' );
		$salary_currency_description = $default_salary_currency
			// translators: %s is the default salary currency code (e.g. USD).
			? sprintf( __( 'Add a salary currency, this field is optional. Leave it empty to use the default salary currency (%s).', 'wp-job-manager' ), $default_salary_currency )
			: __( 'Add a salary currency, this field is optional. Leave it empty to use the default salary currency.', 'wp-job-manager' );

		/**
		 * Filters the fields shown in the job submission form.
		 *
		 * The 2nd argument is the active form id (from `[submit_job_form form_id="..."]`),
		 * or an empty string when the default form is used. Callbacks written for the
		 * single-arg signature keep working.
		 *
		 * @since 1.0.0
		 * @since $$next-version$$ Added the `$form_id` argument.
		 *
		 * @param array  $fields  Field groups, keyed by group, then field key.
		 * @param string $form_id Form id passed to the shortcode (or empty string).
		 */
		$default_fields = apply_filters(
			'submit_job_form_fields',
			[
				'job'     => [
					'job_title'           => [
						'label'       => __( 'Job Title', 'wp-job-manager' ),
						'type'        => 'text',
						'required'    => true,
						'placeholder' => '',
						'priority'    => 1,
					],
					'job_location'        => [
						'label'       => __( 'Location', 'wp-job-manager' ),
						'description' => __( 'Leave this blank if the location is not important', 'wp-job-manager' ),
						'type'        => 'text',
						'required'    => false,
						'placeholder' => __( 'e.g. "London"', 'wp-job-manager' ),
						'priority'    => 2,
					],
					'remote_position'     => [
						'label'       => __( 'Remote Position', 'wp-job-manager' ),
						'description' => __( 'Select if this is a remote position.', 'wp-job-manager' ),
						'type'        => 'checkbox',
						'required'    => false,
						'priority'    => 3,
					],
					'job_type'            => [
						'label'       => __( 'Job type', 'wp-job-manager' ),
						'type'        => $job_type,
						'required'    => true,
						'placeholder' => __( 'Choose job type&hellip;', 'wp-job-manager' ),
						'priority'    => 4,
						'default'     => 'full-time',
						'taxonomy'    => \WP_Job_Manager_Post_Types::TAX_LISTING_TYPE,
					],
					'job_category'        => [
						'label'       => __( 'Job category', 'wp-job-manager' ),
						'type'        => 'term-multiselect',
						'required'    => true,
						'placeholder' => '',
						'priority'    => 5,
						'default'     => '',
						'taxonomy'    => \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY,
					],
					'job_description'     => [
						'label'    => __( 'Description', 'wp-job-manager' ),
						'type'     => 'wp-editor',
						'required' => true,
						'priority' => 6,
					],
					'application'         => [
						'label'       => $application_method_label,
						'type'        => 'text',
						'sanitizer'   => $application_method_sanitizer,
						'required'    => true,
						'placeholder' => $application_method_placeholder,
						'priority'    => 7,
					],
					'job_salary'          => [
						'label'       => __( 'Salary', 'wp-job-manager' ),
						'type'        => 'text',
						'required'    => false,
						'placeholder' => __( 'e.g. 20000', 'wp-job-manager' ),
						'priority'    => 8,
					],
					'job_salary_currency' => [
						'label'       => __( 'Salary Currency', 'wp-job-manager' ),
						'type'        => 'text',
						'required'    => false,
						'placeholder' => $salary_currency_placeholder,
						'description' => $salary_currency_description,
						'priority'    => 9,
					],
					'job_salary_unit'     => [
						'label'       => __( 'Salary Unit', 'wp-job-manager' ),
						'type'        => 'select',
						'options'     => job_manager_get_salary_unit_options(),
						'description' => __( 'Add a salary period unit, this field is optional. Leave it empty to use the default salary unit, if one is defined.', 'wp-job-manager' ),
						'required'    => false,
						'priority'    => 10,
					],
				],
				'company' => [
					'company_name'    => [
						'label'       => __( 'Company name', 'wp-job-manager' ),
						'type'        => 'text',
						'required'    => true,
						'placeholder' => __( 'Enter the name of the company', 'wp-job-manager' ),
						'priority'    => 1,
					],
					'company_website' => [
						'label'       => __( 'Website', 'wp-job-manager' ),
						'type'        => 'text',
						'sanitizer'   => 'url',
						'required'    => false,
						'placeholder' => __( 'http://', 'wp-job-manager' ),
						'priority'    => 2,
					],
					'company_tagline' => [
						'label'       => __( 'Tagline', 'wp-job-manager' ),
						'type'        => 'text',
						'required'    => false,
						'placeholder' => __( 'Briefly describe your company', 'wp-job-manager' ),
						'maxlength'   => 64,
						'priority'    => 3,
					],
					'company_video'   => [
						'label'       => __( 'Video', 'wp-job-manager' ),
						'type'        => 'text',
						'sanitizer'   => 'url',
						'required'    => false,
						'placeholder' => __( 'A link to a video about your company', 'wp-job-manager' ),
						'priority'    => 4,
					],
					'company_twitter' => [
						'label'       => __( 'X / Twitter username', 'wp-job-manager' ),
						'type'        => 'text',
						'required'    => false,
						'placeholder' => __( '@yourcompany', 'wp-job-manager' ),
						'priority'    => 5,
					],
					'company_logo'    => [
						'label'              => __( 'Logo', 'wp-job-manager' ),
						'type'               => 'file',
						'required'           => false,
						'placeholder'        => '',
						'priority'           => 6,
						'ajax'               => true,
						'multiple'           => false,
						'description'        => __( 'Square format recommended (1:1 ratio).', 'wp-job-manager' ),
						'max_size'           => job_manager_get_company_logo_max_size(),
						'allowed_mime_types' => apply_filters(
							'job_manager_company_logo_allowed_mime_types',
							[
								'jpg'  => 'image/jpeg',
								'jpeg' => 'image/jpeg',
								'gif'  => 'image/gif',
								'png'  => 'image/png',
								'webp' => 'image/webp',
							]
						),
					],
				],
			],
			$this->current_form_id
		);

		$this->fields           = $default_fields;
		$this->fields_cache_key = $cache_key;

		if ( ! get_option( 'job_manager_enable_categories' ) || 0 === intval( wp_count_terms( \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY ) ) ) {
			unset( $this->fields['job']['job_category'] );
		}
		if ( ! get_option( 'job_manager_enable_types' ) || 0 === intval( wp_count_terms( \WP_Job_Manager_Post_Types::TAX_LISTING_TYPE ) ) ) {
			unset( $this->fields['job']['job_type'] );
		}
		if ( get_option( 'job_manager_enable_salary' ) ) {
			if ( ! get_option( 'job_manager_enable_salary_currency' ) ) {
				unset( $this->fields['job']['job_salary_currency'] );
			}
			if ( ! get_option( 'job_manager_enable_salary_unit' ) ) {
				unset( $this->fields['job']['job_salary_unit'] );
			}
		} else {
			unset( $this->fields['job']['job_salary'], $this->fields['job']['job_salary_currency'], $this->fields['job']['job_salary_unit'] );
		}
		if ( ! get_option( 'job_manager_enable_remote_position' ) ) {
			unset( $this->fields['job']['remote_position'] );
		}

		if ( get_option( 'job_manager_enable_scheduled_listings' ) ) {
			$this->fields['job']['job_schedule_listing'] = [
				'label'               => __( 'Scheduled Date', 'wp-job-manager' ),
				'description'         => __( 'Optionally set the date when this listing will be published.', 'wp-job-manager' ),
				'type'                => 'date',
				'required'            => false,
				'placeholder'         => '',
				'priority'            => '6.5',
				'restrict_past_dates' => true,
			];
		}

		return $this->fields;
	}

	/**
	 * Use agreement checkbox field on the form?
	 *
	 * @since 1.35.2
	 *
	 * @return bool
	 */
	private function use_agreement_checkbox() {
		return 1 === absint( get_option( 'job_manager_show_agreement_job_submission' ) );
	}

	/**
	 * Checks if application field should use skip email / URL validation.
	 *
	 * @return bool
	 */
	protected function should_application_field_skip_email_url_validation() {
		/**
		 * Force application field to skip email / URL validation.
		 *
		 * @since 1.34.2
		 *
		 * @param bool  $is_forced Whether the application field is forced to skip email / URL validation.
		 */
		return apply_filters( 'job_manager_application_field_skip_email_url_validation', false );
	}

	/**
	 * Validates the posted fields.
	 *
	 * @param array $values
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 * @throws Exception Uploaded file is not a valid mime-type or other validation error.
	 */
	protected function validate_fields( $values ) {
		$attachment_validation = $this->validate_attachment_ownership( $values );
		if ( is_wp_error( $attachment_validation ) ) {
			throw new Exception( $attachment_validation->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Filtered where it is printed.
		}

		foreach ( $this->fields as $group_key => $group_fields ) {
			foreach ( $group_fields as $key => $field ) {
				if (
					$field['required']
					&& ( ! isset( $field['empty'] ) || $field['empty'] )
				) {
					// translators: Placeholder %s is the label for the required field.
					return new WP_Error( 'validation-error', sprintf( __( '%s is a required field', 'wp-job-manager' ), $field['label'] ) );
				}
				if ( ! empty( $field['taxonomy'] ) && in_array( $field['type'], [ 'term-checklist', 'term-select', 'term-multiselect' ], true ) ) {
					if ( is_array( $values[ $group_key ][ $key ] ) ) {
						$check_value = $values[ $group_key ][ $key ];
					} else {
						$check_value = empty( $values[ $group_key ][ $key ] ) ? [] : [ $values[ $group_key ][ $key ] ];
					}
					foreach ( $check_value as $term ) {
						if ( ! term_exists( $term, $field['taxonomy'] ) ) {
							// translators: Placeholder %s is the field label that is did not validate.
							return new WP_Error( 'validation-error', sprintf( __( '%s is invalid', 'wp-job-manager' ), $field['label'] ) );
						}
					}
				}
				if ( 'file' === $field['type'] ) {
					if ( is_array( $values[ $group_key ][ $key ] ) ) {
						$check_value = array_filter( $values[ $group_key ][ $key ] );
					} else {
						$check_value = array_filter( [ $values[ $group_key ][ $key ] ] );
					}
					if ( ! empty( $check_value ) ) {
						foreach ( $check_value as $file_url ) {

							if ( ! is_numeric( $file_url ) ) {
								/**
								 * Set this flag to true to reject files from external URLs during job submission.
								 *
								 * @since 1.34.3
								 *
								 * @param bool   $reject_external_files  The flag.
								 * @param string $key                    The field key.
								 * @param string $group_key              The group.
								 * @param array  $field                  An array containing the information for the field.
								 */
								$reject_external_files = apply_filters( 'job_manager_submit_job_reject_external_files', false, $key, $group_key, $field );

								// Check image path.
								$baseurl = wp_upload_dir()['baseurl'];

								if ( $reject_external_files && 0 !== strpos( $file_url, $baseurl ) ) {
									throw new Exception( __( 'Invalid image path.', 'wp-job-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Filtered where it is printed.
								}
							}

							// Check mime types.
							if ( ! empty( $field['allowed_mime_types'] ) ) {
								// Neither the query string nor the fragment is part of the file name.
								$file_url  = current( preg_split( '/[?#]/', (string) $file_url ) );
								$file_info = wp_check_filetype( $file_url );

								if ( ! is_numeric( $file_url ) && $file_info && ! in_array( $file_info['type'], $field['allowed_mime_types'], true ) ) {
									// translators: Placeholder %1$s is field label; %2$s is the file mime type; %3$s is the allowed mime-types.
									throw new Exception( sprintf( __( '"%1$s" (filetype %2$s) needs to be one of the following file types: %3$s', 'wp-job-manager' ), $field['label'], $file_info['ext'], implode( ', ', array_keys( $field['allowed_mime_types'] ) ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Filtered where it is printed.
								}
							}

							// File values are validated for ownership in validate_attachment_ownership().
							if ( is_numeric( $file_url ) ) {
								continue;
							}
							$file_url = esc_url( $file_url, [ 'http', 'https' ] );
							if ( empty( $file_url ) ) {
								throw new Exception( __( 'Invalid attachment provided.', 'wp-job-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Filtered where it is printed.
							}
						}
					}
				}
				if ( empty( $field['file_limit'] ) && empty( $field['multiple'] ) ) {
					$field['file_limit'] = 1;
				}
				if ( 'file' === $field['type'] && ! empty( $field['file_limit'] ) ) {
					$file_limit = intval( $field['file_limit'] );
					if ( is_array( $values[ $group_key ][ $key ] ) ) {
						$check_value = array_filter( $values[ $group_key ][ $key ] );
					} else {
						$check_value = array_filter( [ $values[ $group_key ][ $key ] ] );
					}
					if ( count( $check_value ) > $file_limit ) {
						// translators: Placeholder %d is the number of files to that users are limited to.
						$message = esc_html__( 'You are only allowed to upload a maximum of %d files.', 'wp-job-manager' );
						if ( ! empty( $field['file_limit_message'] ) ) {
							$message = $field['file_limit_message'];
						}

						throw new Exception( esc_html( sprintf( $message, $file_limit ) ) );
					}
				}
			}
		}

		// Application method.
		if ( ! $this->should_application_field_skip_email_url_validation() && isset( $values['job']['application'] ) ) {
			$allowed_application_method = get_option( 'job_manager_allowed_application_method', '' );
			$application_required       = isset( $this->fields['job']['application']['required'] ) && $this->fields['job']['application']['required'];

			$is_valid = true;

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked earlier when required.
			$posted_value = isset( $_POST['application'] ) ? sanitize_text_field( wp_unslash( $_POST['application'] ) ) : false;
			if ( $posted_value && empty( $values['job']['application'] ) ) {
				$is_valid                                    = false;
				$this->fields['job']['application']['value'] = $posted_value;
			}

			if ( $application_required || ! empty( $values['job']['application'] ) ) {
				switch ( $allowed_application_method ) {
					case 'email':
						if ( ! $is_valid || ! is_email( $values['job']['application'] ) ) {
							throw new Exception( __( 'Please enter a valid application email address', 'wp-job-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Filtered where it is printed.
						}
						break;
					case 'url':
						if ( ! $is_valid || ! filter_var( $values['job']['application'], FILTER_VALIDATE_URL ) ) {
							throw new Exception( __( 'Please enter a valid application URL', 'wp-job-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Filtered where it is printed.
						}
						break;
					default:
						if ( ! is_email( $values['job']['application'] ) ) {
							if ( ! $is_valid || ! filter_var( $values['job']['application'], FILTER_VALIDATE_URL ) ) {
								throw new Exception( __( 'Please enter a valid application email address or URL', 'wp-job-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Filtered where it is printed.
							}
						}
						break;
				}
			}
		}

		/**
		 * Perform additional validation on the job submission fields.
		 *
		 * @since 1.0.4
		 *
		 * @param bool  $is_valid Whether the fields are valid.
		 * @param array $fields   Array of all fields being validated.
		 * @param array $values   Submitted input values.
		 */
		return apply_filters( 'submit_job_form_validate_fields', true, $this->fields, $values );
	}

	/**
	 * Enqueues scripts and styles for editing and posting a job listing.
	 */
	protected function enqueue_job_form_assets() {
		wp_enqueue_script( 'wp-job-manager-job-submission' );

		WP_Job_Manager::register_style( 'wp-job-manager-job-submission', 'css/job-submission.css', [] );
		wp_enqueue_style( 'wp-job-manager-job-submission' );
	}

	/**
	 * Localize frontend scripts that have been enqueued. This should be called
	 * after the fields are rendered, in case some of them enqueue new scripts.
	 *
	 * @deprecated 1.34.1 No longer needed.
	 */
	public function localize_job_form_scripts() {
		_deprecated_function( __METHOD__, '1.34.1' );
	}

	/**
	 * Returns an array of the job types indexed by slug. (Unused)
	 *
	 * @return array
	 */
	private function job_types() {
		$options = [];
		$terms   = get_job_listing_types();
		foreach ( $terms as $term ) {
			$options[ $term->slug ] = $term->name;
		}
		return $options;
	}

	/**
	 * Displays the form.
	 *
	 * @param array $atts Shortcode attributes forwarded from the shortcode handler.
	 */
	public function submit( $atts = [] ) {
		if ( isset( $atts['form_id'] ) ) {
			$this->current_form_id = sanitize_text_field( $atts['form_id'] );
		}
		$this->init_fields();

		// Load data if necessary.
		if ( $this->job_id ) {
			$job = get_post( $this->job_id );
			foreach ( $this->fields as $group_key => $group_fields ) {
				foreach ( $group_fields as $key => $field ) {
					if ( isset( $this->fields[ $group_key ][ $key ]['value'] ) ) {
						continue;
					}

					switch ( $key ) {
						case 'job_title':
							$this->fields[ $group_key ][ $key ]['value'] = $job->post_title;
							break;
						case 'job_description':
							$this->fields[ $group_key ][ $key ]['value'] = $job->post_content;
							break;
						case 'job_type':
							$this->fields[ $group_key ][ $key ]['value'] = wp_get_object_terms( $job->ID, \WP_Job_Manager_Post_Types::TAX_LISTING_TYPE, [ 'fields' => 'ids' ] );
							if ( ! job_manager_multi_job_type() ) {
								$this->fields[ $group_key ][ $key ]['value'] = current( $this->fields[ $group_key ][ $key ]['value'] );
							}
							break;
						case 'job_category':
							$this->fields[ $group_key ][ $key ]['value'] = wp_get_object_terms( $job->ID, \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY, [ 'fields' => 'ids' ] );
							break;
						case 'company_logo':
							$this->fields[ $group_key ][ $key ]['value'] = has_post_thumbnail( $job->ID ) ? get_post_thumbnail_id( $job->ID ) : get_post_meta( $job->ID, '_' . $key, true );
							break;
						default:
							$this->fields[ $group_key ][ $key ]['value'] = get_post_meta( $job->ID, '_' . $key, true );
							break;
					}
				}
			}

			$this->fields = apply_filters( 'submit_job_form_fields_get_job_data', $this->fields, $job );

			// Get user meta.
		} elseif ( is_user_logged_in() && empty( $_POST['submit_job'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Safe input.
			if ( ! empty( $this->fields['company'] ) ) {
				foreach ( $this->fields['company'] as $key => $field ) {
					$this->fields['company'][ $key ]['value'] = get_user_meta( get_current_user_id(), '_' . $key, true );
				}
			}
			if ( ! empty( $this->fields['job']['application'] ) ) {
				$allowed_application_method = get_option( 'job_manager_allowed_application_method', '' );
				if ( 'url' !== $allowed_application_method ) {
					$current_user                                = wp_get_current_user();
					$this->fields['job']['application']['value'] = $current_user->user_email;
				}
			}
			$this->fields = apply_filters( 'submit_job_form_fields_get_user_data', $this->fields, get_current_user_id() );
		}

		$this->enqueue_job_form_assets();
		get_job_manager_template(
			'job-submit.php',
			[
				'form'               => $this->form_name,
				'form_id'            => $this->current_form_id,
				'job_id'             => $this->get_job_id(),
				'resume_edit'        => $this->resume_edit,
				'action'             => $this->get_action(),
				'job_fields'         => $this->get_fields( 'job' ),
				'company_fields'     => $this->get_fields( 'company' ),
				'step'               => $this->get_step(),
				'can_continue_later' => $this->can_continue_later(),
				'submit_button_text' => apply_filters( 'submit_job_form_submit_button_text', __( 'Preview', 'wp-job-manager' ) ),
			]
		);
	}

	/**
	 * Handles the submission of form data.
	 *
	 * @throws Exception On validation error.
	 */
	public function submit_handler() {
		try {
			// Round-trip the active form id (set by the shortcode, echoed in the submit template).
			// Only accept a short slug; anything else is discarded to keep the value out of
			// the `submit_job_form_fields` filter.
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked below; value is used only to switch field sets.
			if ( ! empty( $_POST['form_id'] ) ) {
				$candidate             = sanitize_text_field( wp_unslash( $_POST['form_id'] ) );
				$this->current_form_id = ( strlen( $candidate ) <= 32 && preg_match( '/\A[A-Za-z0-9_-]+\z/', $candidate ) ) ? $candidate : '';
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Input is used safely. Nonce checked below when possible.
			$is_saving_draft = $this->can_continue_later() && ! empty( $_POST['save_draft'] );

			if ( empty( $_POST['submit_job'] ) && ! $is_saving_draft ) {
				return;
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			// Check the request before reading the posted fields.
			$this->check_submit_form_nonce_field();

			if ( ! job_manager_user_can_post_job() && ! job_manager_user_can_edit_job( $this->job_id ) ) {
				if ( is_user_logged_in() ) {
					throw new Exception( __( 'You do not have permission to post a listing.', 'wp-job-manager' ) );
				}

				throw new Exception( __( 'You must be signed in to post a new listing.', 'wp-job-manager' ) );
			}

			/**
			 * Validate the job submission request before the posted fields are read.
			 *
			 * Reading the posted fields writes any uploaded files, so checks that gate the
			 * submission as a whole — the captcha, the agreement checkbox — belong on this
			 * filter, not on `submit_job_form_validate_fields`, which runs after the files
			 * are already on disk.
			 *
			 * @since 2.4.10
			 *
			 * @param bool|WP_Error $is_valid        Whether the request is valid.
			 * @param bool          $is_saving_draft Whether the submission is a draft save.
			 */
			$request_validation = apply_filters( 'submit_job_form_validate_request', true, $is_saving_draft );

			if ( is_wp_error( $request_validation ) ) {
				throw new Exception( $request_validation->get_error_message() );
			}

			// Init fields.
			$this->init_fields();

			// Get posted values.
			$values = $this->get_posted_fields();

			// Keep an attachment the submitter may not use out of the re-rendered form, so a
			// validation failure cannot echo a foreign attachment's file URL back to them.
			$this->scrub_unusable_attachment_field_values();

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Input is used safely. Nonce checked above when possible.
			$input_create_account_username        = isset( $_POST['create_account_username'] ) ? sanitize_text_field( wp_unslash( $_POST['create_account_username'] ) ) : false;
			$input_create_account_password        = isset( $_POST['create_account_password'] ) ? sanitize_text_field( wp_unslash( $_POST['create_account_password'] ) ) : false;
			$input_create_account_password_verify = isset( $_POST['create_account_password_verify'] ) ? sanitize_text_field( wp_unslash( $_POST['create_account_password_verify'] ) ) : false;
			$input_create_account_email           = isset( $_POST['create_account_email'] ) ? sanitize_text_field( wp_unslash( $_POST['create_account_email'] ) ) : false;
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			// Validate fields.
			if ( $is_saving_draft ) {
				// Drafts skip validate_fields() (incomplete forms are allowed), but attachment
				// ownership must still be enforced so a draft can't bind another user's attachment.
				$validation_status = $this->validate_attachment_ownership( $values );

				if ( ! is_wp_error( $validation_status ) ) {
					/**
					 * Perform additional validation on the job submission fields when saving drafts.
					 *
					 * @since 1.33.1
					 *
					 * @param bool  $is_valid Whether the fields are valid.
					 * @param array $fields   Array of all fields being validated.
					 * @param array $values   Submitted input values.
					 */
					$validation_status = apply_filters( 'submit_draft_job_form_validate_fields', true, $this->fields, $values );
				}
			} else {
				$validation_status = $this->validate_fields( $values );
			}

			if ( is_wp_error( $validation_status ) ) {
				throw new Exception( $validation_status->get_error_message() );
			}

			// Account creation.
			if ( ! is_user_logged_in() ) {
				$create_account = false;

				if ( job_manager_enable_registration() ) {
					if ( job_manager_user_requires_account() ) {
						if ( ! job_manager_generate_username_from_email() && empty( $input_create_account_username ) ) {
							throw new Exception( __( 'Please enter a username.', 'wp-job-manager' ) );
						}
						if ( ! wpjm_use_standard_password_setup_email() ) {
							if ( empty( $input_create_account_password ) ) {
								throw new Exception( __( 'Please enter a password.', 'wp-job-manager' ) );
							}
						}
						if ( empty( $input_create_account_email ) ) {
							throw new Exception( __( 'Please enter your email address.', 'wp-job-manager' ) );
						}
					}

					if ( ! wpjm_use_standard_password_setup_email() && ! empty( $input_create_account_password ) ) {
						if ( empty( $input_create_account_password_verify ) || $input_create_account_password_verify !== $input_create_account_password ) {
							throw new Exception( __( 'Passwords must match.', 'wp-job-manager' ) );
						}
						if ( ! wpjm_validate_new_password( sanitize_text_field( wp_unslash( $input_create_account_password ) ) ) ) {
							$password_hint = wpjm_get_password_rules_hint();
							if ( $password_hint ) {
								// translators: Placeholder %s is the password hint.
								throw new Exception( sprintf( __( 'Invalid Password: %s', 'wp-job-manager' ), $password_hint ) );
							} else {
								throw new Exception( __( 'Password is not valid.', 'wp-job-manager' ) );
							}
						}
					}

					if ( ! empty( $input_create_account_email ) ) {
						$create_account = wp_job_manager_create_account(
							[
								'username' => ( job_manager_generate_username_from_email() || empty( $input_create_account_username ) ) ? '' : $input_create_account_username,
								'password' => ( wpjm_use_standard_password_setup_email() || empty( $input_create_account_password ) ) ? '' : $input_create_account_password,
								'email'    => sanitize_text_field( wp_unslash( $input_create_account_email ) ),
								/**
								 * Allow customization of new user creation role
								 *
								 * @param string                         $role     New user registration role (pulled from 'job_manager_registration_role' option)
								 * @param array                          $values   Submitted input values.
								 * @param WP_Job_Manager_Form_Submit_Job $this     Current class object
								 *
								 * @since 1.35.0
								 */
								'role'     => apply_filters( 'submit_job_form_create_account_role', get_option( 'job_manager_registration_role' ), $values, $this ),
							]
						);
					}
				}

				if ( is_wp_error( $create_account ) ) {
					throw new Exception( $create_account->get_error_message() );
				}
			}

			if ( job_manager_user_requires_account() && ! is_user_logged_in() ) {
				throw new Exception( __( 'You must be signed in to post a new listing.', 'wp-job-manager' ) );
			}

			$post_status = '';
			if ( $is_saving_draft ) {
				$post_status = 'draft';
			} elseif ( ! $this->job_id || 'draft' === get_post_status( $this->job_id ) ) {
				$post_status = 'preview';
			}

			// Update the job.
			$this->save_job( $values['job']['job_title'], $values['job']['job_description'], $post_status, $values );
			$this->update_job_data( $values );

			// Mark this job as a public submission so the submission hook is fired.
			update_post_meta( $this->job_id, '_public_submission', true );

			// Store the originating `form_id` so the edit form rebuilds the same field set
			// even when the dashboard edit page can't thread it through via shortcode `$atts`.
			// Delete the meta when no form id is active so a stale value from an earlier
			// submission doesn't bleed into a later edit on the default `[submit_job_form]`.
			if ( $this->current_form_id ) {
				update_post_meta( $this->job_id, '_form_id', $this->current_form_id );
			} else {
				delete_post_meta( $this->job_id, '_form_id' );
			}

			if ( $this->job_id ) {
				// Reset the `_filled` flag.
				update_post_meta( $this->job_id, '_filled', 0 );
			}

			if ( $is_saving_draft ) {
				$job_dashboard_page_id = get_option( 'job_manager_job_dashboard_page_id', false );

				// translators: placeholder is the URL to the job dashboard page.
				$this->add_message( sprintf( __( 'Draft was saved. Job listing drafts can be resumed from the <a href="%s">job dashboard</a>.', 'wp-job-manager' ), esc_url( get_permalink( $job_dashboard_page_id ) ) ) );
			} else {
				// Successful, show next step.
				$this->step++;
			}
		} catch ( Exception $e ) {
			$this->add_error( $e->getMessage() );
			return;
		}
	}

	/**
	 * Updates or creates a job listing from posted data.
	 *
	 * @param  string $post_title
	 * @param  string $post_content
	 * @param  string $status
	 * @param  array  $values
	 * @param  bool   $update_slug
	 */
	protected function save_job( $post_title, $post_content, $status = 'preview', $values = [], $update_slug = true ) {
		$job_data = [
			'post_title'     => $post_title,
			'post_content'   => $post_content,
			'post_type'      => \WP_Job_Manager_Post_Types::PT_LISTING,
			'comment_status' => 'closed',
		];

		if ( ! empty( $values['job']['job_schedule_listing'] ) ) {
			$is_scheduled_date = $this->apply_scheduled_date( $job_data, $values['job']['job_schedule_listing'] );

			if ( ! $is_scheduled_date ) {
				unset( $values['job']['job_schedule_listing'] );
			}
		}

		if ( $update_slug ) {
			$job_slug = [];

			// Prepend with company name.
			if ( apply_filters( 'submit_job_form_prefix_post_name_with_company', true ) && ! empty( $values['company']['company_name'] ) ) {
				$job_slug[] = $values['company']['company_name'];
			}

			// Prepend location.
			if ( apply_filters( 'submit_job_form_prefix_post_name_with_location', true ) && ! empty( $values['job']['job_location'] ) ) {
				$job_slug[] = $values['job']['job_location'];
			}

			// Prepend with job type.
			if ( apply_filters( 'submit_job_form_prefix_post_name_with_job_type', true ) && ! empty( $values['job']['job_type'] ) ) {
				if ( ! job_manager_multi_job_type() ) {
					$job_slug[] = $values['job']['job_type'];
				} else {
					$terms = $values['job']['job_type'];

					foreach ( $terms as $term ) {
						$term = get_term_by( 'id', intval( $term ), \WP_Job_Manager_Post_Types::TAX_LISTING_TYPE );

						if ( $term ) {
							$job_slug[] = $term->slug;
						}
					}
				}
			}

			$job_slug[]            = $post_title;
			$job_data['post_name'] = sanitize_title( implode( '-', $job_slug ) );
		}

		if ( $status ) {
			$job_data['post_status'] = $status;
		}

		$job_data = apply_filters( 'submit_job_form_save_job_data', $job_data, $post_title, $post_content, $status, $values );

		if ( $this->job_id ) {
			$job_data['ID'] = $this->job_id;
			wp_update_post( $job_data );
		} else {
			$this->job_id = wp_insert_post( $job_data );

			if ( ! headers_sent() ) {
				$submitting_key = wp_generate_password( 32, false );

				$cookie_options = [
					'expires'  => 0,
					'path'     => COOKIEPATH,
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				];

				setcookie( 'wp-job-manager-submitting-job-id', $this->job_id, $cookie_options );
				setcookie( 'wp-job-manager-submitting-job-key', $submitting_key, $cookie_options );

				update_post_meta( $this->job_id, '_submitting_key', $submitting_key );
			}
		}
	}

	/**
	 * Validates that every file referenced in the posted file fields — by attachment ID or by
	 * URL — is owned by (or usable by) the current user.
	 *
	 * Shared by the normal ({@see validate_fields()}) and the draft-save submission paths so a
	 * draft save cannot bind another user's attachment (e.g. as a company logo / featured image)
	 * — the draft path skips validate_fields() and would otherwise reach the sink unchecked.
	 *
	 * @since 2.4.6
	 * @since 2.4.10 URL values are validated too, not only attachment IDs.
	 *
	 * @param array $values Submitted input values.
	 * @return bool|WP_Error True when all referenced attachments are authorized, WP_Error otherwise.
	 */
	protected function validate_attachment_ownership( $values ) {
		foreach ( $this->fields as $group_key => $group_fields ) {
			foreach ( $group_fields as $key => $field ) {
				if ( 'file' !== $field['type'] || ! isset( $values[ $group_key ][ $key ] ) ) {
					continue;
				}

				$file_urls = is_array( $values[ $group_key ][ $key ] ) ? $values[ $group_key ][ $key ] : [ $values[ $group_key ][ $key ] ];

				foreach ( array_filter( $file_urls ) as $file_url ) {
					if ( is_numeric( $file_url ) ) {
						$attachment_id = absint( $file_url );

						if ( ! $attachment_id ) {
							continue;
						}

						// The last two allowances are only safe because both consult server-side
						// state, never the request: $this->job_id is set only for a listing the
						// current user may edit (or is mid-submitting), and the user meta is
						// written by this class only after this same check passed. They permit
						// reusing a value already offered back to the submitter, NOT an arbitrary
						// foreign ID — do not loosen either to accept request-supplied values.
						//
						// The existence check gates all three: a numeric ID that no longer resolves
						// to an attachment (the media item was deleted) would otherwise pass on a
						// stale saved value, fail silently at the sink — set_post_thumbnail()
						// ignores a dead ID — and then be written straight back to the saved value,
						// so the listing would publish with no logo and never self-heal.
						if ( ! $this->is_usable_attachment( $attachment_id, $group_key, $key ) ) {
							// Tell the submitter how to recover. The rejected value is one the form
							// offered them (a saved logo), so "invalid" alone leaves them stuck.
							return new WP_Error(
								'validation-error',
								sprintf(
									// translators: Placeholder %s is the label of the file field, e.g. "Company Logo".
									__( 'The saved file for "%s" is no longer available to use. Please upload it again, or remove it, and resubmit.', 'wp-job-manager' ),
									$field['label']
								)
							);
						}
					} else {
						$file_url = esc_url( (string) $file_url, [ 'http', 'https' ] );

						// An empty escape result is rejected by validate_fields(), and create_attachment() drops it.
						if ( '' !== $file_url && ! $this->is_usable_file_url( $file_url, $group_key, $key ) ) {
							return new WP_Error(
								'validation-error',
								sprintf(
									// translators: Placeholder %s is the label of the file field, e.g. "Company Logo".
									__( 'The saved file for "%s" is no longer available to use. Please upload it again, or remove it, and resubmit.', 'wp-job-manager' ),
									$field['label']
								)
							);
						}
					}
				}
			}
		}

		return true;
	}

	/**
	 * Whether the current user may reference the given file URL in a file field: it has to be
	 * already saved on the listing being edited, be a file the current visitor uploaded through
	 * a WP Job Manager form, or resolve to a media library attachment they may use.
	 *
	 * Unlike numeric values, which always reference media library attachments, a file field URL
	 * usually names a fresh upload that only becomes an attachment when the listing is saved —
	 * so ownership has to be established from the upload itself, not from the media library.
	 *
	 * @since 2.4.10
	 *
	 * @param string $file_url  File URL, escaped by `esc_url()`.
	 * @param string $group_key Field group key.
	 * @param string $key       Field key.
	 * @return bool
	 */
	protected function is_usable_file_url( $file_url, $group_key, $key ) {
		if ( $this->is_existing_listing_file_url( $file_url, $key ) ) {
			return true;
		}

		if ( job_manager_is_submitter_uploaded_file( $file_url ) ) {
			return true;
		}

		// A URL that resolves to a media library attachment may be used under the same rules
		// as a numeric attachment reference.
		$attachment_id = attachment_url_to_postid( $file_url );

		return $attachment_id && $this->is_usable_attachment( $attachment_id, $group_key, $key );
	}

	/**
	 * Determines whether a file URL is already the persisted value of a file field on the
	 * listing currently being edited. Like {@see is_existing_listing_attachment()}, this
	 * carries a value forward that is already bound to a listing the current user may edit,
	 * not an arbitrary request-supplied URL: $this->job_id is set only for a listing the
	 * current user may edit or is mid-submitting.
	 *
	 * @since 2.4.10
	 *
	 * @param string $file_url File URL, escaped by `esc_url()`.
	 * @param string $key      Field key.
	 * @return bool
	 */
	protected function is_existing_listing_file_url( $file_url, $key ) {
		if ( ! $this->job_id ) {
			return false;
		}

		$existing = get_post_meta( $this->job_id, '_' . $key, true );
		$existing = is_array( $existing ) ? $existing : [ $existing ];
		$existing = array_map( 'esc_url', array_filter( $existing, 'is_string' ) );

		return in_array( $file_url, $existing, true );
	}

	/**
	 * Whether the current user may reference the given attachment ID in a file field,
	 * either because they own it / can edit it or because the form legitimately offered
	 * it back to them (an existing listing attachment or a saved company value). Gated on
	 * the attachment still existing.
	 *
	 * @since 2.4.7
	 *
	 * @param int    $attachment_id Attachment post ID.
	 * @param string $group_key     Field group key.
	 * @param string $key           Field key.
	 * @return bool
	 */
	protected function is_usable_attachment( $attachment_id, $group_key, $key ) {
		return 'attachment' === get_post_type( $attachment_id )
			&& (
				$this->is_attachment_authorized_for_current_user( $attachment_id )
				|| $this->is_existing_listing_attachment( $attachment_id, $key )
				|| $this->is_saved_user_attachment( $attachment_id, $group_key, $key )
			);
	}

	/**
	 * Blanks file-field values the current user may not use before the form is
	 * re-rendered.
	 *
	 * A validation failure re-renders the submit form with the posted values, and
	 * templates/form-fields/uploaded-file-html.php resolves a numeric file value to its
	 * attachment URL with no authorization check. A submitter could therefore post a
	 * foreign attachment ID as `current_<field>`, have validation refuse it, and read the
	 * refused attachment's file URL back from the re-rendered form — reaching media that
	 * WordPress itself withholds (e.g. an attachment parented to a private post). Dropping
	 * the unusable value from the rendered field state closes that path while leaving the
	 * validation message intact (it reads the untouched $values).
	 *
	 * @since 2.4.7
	 */
	protected function scrub_unusable_attachment_field_values() {
		foreach ( $this->fields as $group_key => $group_fields ) {
			foreach ( $group_fields as $key => $field ) {
				if ( 'file' !== $field['type'] || ! isset( $field['value'] ) ) {
					continue;
				}

				$is_array = is_array( $field['value'] );
				$values   = $is_array ? $field['value'] : [ $field['value'] ];

				foreach ( $values as $index => $value ) {
					if ( is_numeric( $value ) && absint( $value ) && ! $this->is_usable_attachment( absint( $value ), $group_key, $key ) ) {
						unset( $values[ $index ] );
					}
				}

				$this->fields[ $group_key ][ $key ]['value'] = $is_array ? array_values( $values ) : ( reset( $values ) ?: '' );
			}
		}
	}

	/**
	 * Checks whether the current user is allowed to reuse an existing attachment
	 * by referencing its numeric ID in a file field (e.g. the company logo).
	 *
	 * Without this check a submitter could bind another user's attachment to their
	 * own listing — and expose it through the public listing output — by supplying
	 * a foreign attachment ID in the hidden `current_<field>` value.
	 *
	 * @since 2.4.5
	 *
	 * @param int $attachment_id Attachment post ID.
	 * @return bool True if the current user may use the attachment.
	 */
	protected function is_attachment_authorized_for_current_user( $attachment_id ) {
		$attachment = get_post( $attachment_id );

		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			return false;
		}

		// The user owns the attachment (the normal case: they uploaded it). User 0 never owns
		// anything: guest uploads are stored with post_author 0 and a logged-out visitor's ID
		// is also 0, which must not make every guest the owner of every guest upload. A guest's
		// own files are covered by the per-visitor upload record and by the listing they are
		// mid-submitting ({@see is_existing_listing_attachment()}).
		$user_id = get_current_user_id();
		if ( $user_id && $user_id === (int) $attachment->post_author ) {
			return true;
		}

		// Or has the capability to edit it (e.g. an admin editing another user's listing).
		return current_user_can( 'edit_post', $attachment_id );
	}

	/**
	 * Determines whether an attachment is already the persisted value of a file
	 * field on the listing currently being edited.
	 *
	 * A user who passed the edit-permission gate for a listing ($this->job_id is
	 * only set for listings the current user may edit or is mid-submitting) is
	 * allowed to carry that listing's existing attachment forward on save, even
	 * when they are not the attachment's author — e.g. when a site admin uploaded
	 * or replaced the logo on their behalf. This is not an arbitrary foreign ID:
	 * it is the value already bound to a listing the user is authorized to edit.
	 *
	 * @since 2.4.6
	 *
	 * @param int    $attachment_id Attachment post ID.
	 * @param string $key           Field key (e.g. 'company_logo').
	 * @return bool True when the attachment is the listing's existing value for the field.
	 */
	protected function is_existing_listing_attachment( $attachment_id, $key ) {
		if ( ! $this->job_id ) {
			return false;
		}

		// Mirrors how the edit form pre-populates the field value in get_fields().
		if ( 'company_logo' === $key && has_post_thumbnail( $this->job_id ) ) {
			$existing = get_post_thumbnail_id( $this->job_id );
		} else {
			$existing = get_post_meta( $this->job_id, '_' . $key, true );
		}

		$existing_ids = array_map( 'absint', is_array( $existing ) ? $existing : [ $existing ] );

		return in_array( absint( $attachment_id ), $existing_ids, true );
	}

	/**
	 * Determines whether an attachment is the current user's own saved value for a
	 * company field, as persisted by one of their previous submissions.
	 *
	 * A new submission has no listing to read from, so it pre-populates the company
	 * fields from the submitter's user meta ({@see submit()}) — their saved company
	 * logo is offered back to them on the next listing. That meta is written by this
	 * class alone ({@see update_job_data()}) and only after this same ownership check
	 * has passed, so it records an attachment the user was already authorized to use,
	 * even when they did not author it — e.g. a site admin uploaded or replaced the
	 * logo on their listing. It is server-side state, not a request-supplied ID.
	 *
	 * @since 2.4.6
	 *
	 * @param int    $attachment_id Attachment post ID.
	 * @param string $group_key     Field group. Only 'company' is pre-populated from user meta.
	 * @param string $key           Field key (e.g. 'company_logo').
	 * @return bool True when the attachment is the current user's saved value for the field.
	 */
	protected function is_saved_user_attachment( $attachment_id, $group_key, $key ) {
		$user_id = get_current_user_id();

		// Mirrors the scope of the user-meta pre-population in submit(): a new listing
		// (no job_id), a logged-in submitter, the company group only. Editing reads from
		// the listing instead — is_existing_listing_attachment() covers that path — and
		// guests have no saved value to reuse. Keeping this no broader than the
		// pre-population it mirrors is what stops it becoming a general-purpose bypass.
		if ( $this->job_id || ! $user_id || 'company' !== $group_key ) {
			return false;
		}

		$saved = get_user_meta( $user_id, '_' . $key, true );

		$saved_ids = array_map( 'absint', is_array( $saved ) ? $saved : [ $saved ] );

		return in_array( absint( $attachment_id ), $saved_ids, true );
	}

	/**
	 * Creates a file attachment.
	 *
	 * @param  string $attachment_url
	 * @return int attachment id.
	 */
	protected function create_attachment( $attachment_url ) {
		include_once ABSPATH . 'wp-admin/includes/image.php';
		include_once ABSPATH . 'wp-admin/includes/media.php';

		$upload_dir     = wp_upload_dir();
		$attachment_url = esc_url( $attachment_url, [ 'http', 'https' ] );
		if ( empty( $attachment_url ) ) {
			return 0;
		}

		$attachment_url_parts = wp_parse_url( $attachment_url );

		$scheme = $attachment_url_parts['scheme'] ?? '';
		$host   = $attachment_url_parts['host'] ?? '';
		$path   = $attachment_url_parts['path'] ?? '';

		// Relative paths aren't allowed.
		if ( false !== strpos( $path, '../' ) ) {
			return 0;
		}

		$attachment_url = sprintf( '%s://%s%s', $scheme, $host, $path );

		// A frontend upload always resolves to a file inside the uploads directory, so map
		// only the uploads URL to its path and require the result to sit under it. Mapping
		// WP_CONTENT_URL or site_url() as well would let a crafted URL such as
		// site_url( '/wp-config.php' ) resolve to a path at the WordPress root that still
		// passes a containment check against ABSPATH; that path is then stored verbatim in
		// `_wp_attached_file`, relocating core's attachment-deletion fence out of
		// wp-content/uploads and letting an arbitrary in-tree file be deleted with the
		// attachment. Anything that does not map into the uploads directory — a remote
		// origin, a scheme-relative //host/... URL, or an in-tree path elsewhere on disk —
		// is not one of our uploads and is refused.
		$uploads_basedir = trailingslashit( $upload_dir['basedir'] );
		$attachment_url  = str_replace( trailingslashit( $upload_dir['baseurl'] ), $uploads_basedir, $attachment_url );
		if ( empty( $attachment_url ) || ! is_string( $attachment_url ) ) {
			return 0;
		}

		if ( 0 !== strpos( $attachment_url, $uploads_basedir ) ) {
			return 0;
		}

		// Reuse an identical attachment the current user already owns rather than
		// inserting a duplicate. Prevents unbounded Media Library growth from the
		// same logo being uploaded on every submission.
		$reusable_id = $this->find_reusable_attachment( $attachment_url );
		if ( $reusable_id ) {
			return $reusable_id;
		}

		$attachment = [
			'post_title'   => wpjm_get_the_job_title( $this->job_id ),
			'post_content' => '',
			'post_status'  => 'inherit',
			'post_parent'  => $this->job_id,
			'guid'         => $attachment_url,
		];

		$info = wp_check_filetype( $attachment_url );
		if ( $info ) {
			$attachment['post_mime_type'] = $info['type'];
		}

		$attachment_id = wp_insert_attachment( $attachment, $attachment_url, $this->job_id );

		if ( ! is_wp_error( $attachment_id ) ) {
			$hash = md5_file( $attachment_url );
			if ( $hash ) {
				update_post_meta( $attachment_id, self::ATTACHMENT_HASH_META_KEY, $hash );
			}
			wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $attachment_url ) );
			return $attachment_id;
		}

		return 0;
	}

	/**
	 * Finds an existing attachment owned by the current user whose file content
	 * matches the given local file, so an identical re-upload reuses it instead
	 * of creating a duplicate.
	 *
	 * Reuse is scoped to the current user's own attachments: a guest (no user ID)
	 * always gets a fresh attachment, and one user's upload can never be bound to
	 * another user's attachment, preserving the attachment-ownership boundary.
	 *
	 * @since 2.4.6
	 *
	 * @param string $file_path Absolute path to the uploaded file.
	 * @return int Attachment ID to reuse, or 0 when none matches.
	 */
	protected function find_reusable_attachment( $file_path ) {
		$user_id = get_current_user_id();
		if ( ! $user_id || ! is_file( $file_path ) ) {
			return 0;
		}

		$hash = md5_file( $file_path );
		if ( ! $hash ) {
			return 0;
		}

		$existing = get_posts(
			[
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'author'         => $user_id,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::ATTACHMENT_HASH_META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $hash, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			]
		);

		return empty( $existing ) ? 0 : absint( reset( $existing ) );
	}

	/**
	 * Sets job meta and terms based on posted values.
	 *
	 * @param  array $values
	 */
	protected function update_job_data( $values ) {
		// Set defaults.
		add_post_meta( $this->job_id, '_filled', 0, true );
		add_post_meta( $this->job_id, '_featured', 0, true );

		$maybe_attach = [];

		// Loop fields and save meta and term data.
		foreach ( $this->fields as $group_key => $group_fields ) {
			foreach ( $group_fields as $key => $field ) {
				// Save taxonomies.
				if ( ! empty( $field['taxonomy'] ) ) {
					if ( is_array( $values[ $group_key ][ $key ] ) ) {
						wp_set_object_terms( $this->job_id, $values[ $group_key ][ $key ], $field['taxonomy'], false );
					} else {
						wp_set_object_terms( $this->job_id, [ $values[ $group_key ][ $key ] ], $field['taxonomy'], false );
					}

					// Company logo is a featured image.
				} elseif ( 'company_logo' === $key ) {
					$attachment_id = is_numeric( $values[ $group_key ][ $key ] ) ? absint( $values[ $group_key ][ $key ] ) : $this->create_attachment( $values[ $group_key ][ $key ] );
					if ( empty( $attachment_id ) ) {
						delete_post_thumbnail( $this->job_id );
					} else {
						set_post_thumbnail( $this->job_id, $attachment_id );
					}

					// Guests have no saved company values; user 0 must not accumulate shared meta.
					if ( is_user_logged_in() ) {
						update_user_meta( get_current_user_id(), '_company_logo', $attachment_id );
					}

					// Save meta data.
				} else {
					update_post_meta( $this->job_id, '_' . $key, $values[ $group_key ][ $key ] );

					// Handle attachments.
					if ( 'file' === $field['type'] ) {
						if ( is_array( $values[ $group_key ][ $key ] ) ) {
							foreach ( $values[ $group_key ][ $key ] as $file_url ) {
								$maybe_attach[] = $file_url;
							}
						} else {
							$maybe_attach[] = $values[ $group_key ][ $key ];
						}
					}
				}
			}
		}

		$maybe_attach = array_filter( $maybe_attach );

		// Handle attachments.
		if ( count( $maybe_attach ) && apply_filters( 'job_manager_attach_uploaded_files', true ) ) {
			// Get attachments.
			$attachments     = get_posts( 'post_parent=' . $this->job_id . '&post_type=attachment&fields=ids&numberposts=-1' );
			$attachment_urls = [];

			// Loop attachments already attached to the job.
			foreach ( $attachments as $attachment_id ) {
				$attachment_urls[] = wp_get_attachment_url( $attachment_id );
			}

			foreach ( $maybe_attach as $attachment_url ) {
				if ( ! in_array( $attachment_url, $attachment_urls, true ) ) {
					$this->create_attachment( $attachment_url );
				}
			}
		}

		// And user meta to save time in future.
		if ( is_user_logged_in() ) {
			update_user_meta( get_current_user_id(), '_company_name', isset( $values['company']['company_name'] ) ? $values['company']['company_name'] : '' );
			update_user_meta( get_current_user_id(), '_company_website', isset( $values['company']['company_website'] ) ? $values['company']['company_website'] : '' );
			update_user_meta( get_current_user_id(), '_company_tagline', isset( $values['company']['company_tagline'] ) ? $values['company']['company_tagline'] : '' );
			update_user_meta( get_current_user_id(), '_company_twitter', isset( $values['company']['company_twitter'] ) ? $values['company']['company_twitter'] : '' );
			update_user_meta( get_current_user_id(), '_company_video', isset( $values['company']['company_video'] ) ? $values['company']['company_video'] : '' );
		}

		do_action( 'job_manager_update_job_data', $this->job_id, $values );
	}

	/**
	 * Displays preview of Job Listing.
	 */
	public function preview() {
		global $post, $job_preview;

		if ( $this->job_id ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Job preview depends on temporary override. Reset below.
			$post              = get_post( $this->job_id );
			$job_preview       = true;
			$post->post_status = 'preview';

			setup_postdata( $post );

			get_job_manager_template(
				'job-preview.php',
				[
					'form' => $this,
				]
			);

			wp_reset_postdata();
		}
	}

	/**
	 * Helper which formats the scheduled date and sets the appropriate dates in the job data.
	 *
	 * @param array  $job_data       The job data array to modify.
	 * @param string $scheduled_date The scheduled date.
	 *
	 * @return bool True when the scheduled date is a valid future date, false otherwise.
	 */
	public static function apply_scheduled_date( array &$job_data, string $scheduled_date ): bool {
		$maybe_formatted_date = self::maybe_format_future_datetime( $scheduled_date );

		if ( false === $maybe_formatted_date ) {
			$job_data['post_date']     = current_time( 'mysql' );
			$job_data['post_date_gmt'] = current_time( 'mysql', 1 );

			return false;
		}

		$job_data['post_date']     = $maybe_formatted_date;
		$job_data['post_date_gmt'] = $maybe_formatted_date;

		return true;
	}

	/**
	 * Checks that a string is a valid future datetime. Formats datetime for post date.
	 *
	 * @param string $maybe_date_string The date to format.
	 *
	 * @return false|mixed
	 */
	private static function maybe_format_future_datetime( string $maybe_date_string ) {
		if ( empty( $maybe_date_string ) ) {
			return false;
		}

		$time = strtotime( $maybe_date_string );
		if ( false === $time ) {
			return false;
		}

		if ( $time < time() ) {
			return false;
		}

		$fmt = 'Y-m-d H:i:s';
		return wp_date( $fmt, $time );
	}

	/**
	 * Handles the preview step form response.
	 */
	public function preview_handler() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Input is used safely.
		if ( empty( $_POST ) ) {
			return;
		}

		$this->check_preview_form_nonce_field();

		// Edit = show submit form again.
		if ( ! empty( $_POST['edit_job'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Input is used safely.
			$this->step --;
		}

		// Continue = change job status then show next screen.
		if ( ! empty( $_POST['continue'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Input is used safely.
			$job = get_post( $this->job_id );

			if ( $job instanceof WP_Post && in_array( $job->post_status, [ 'preview', 'expired' ], true ) ) {
				// Renewals of already-counted listings (e.g. `expired`) publish directly:
				// they do not increase the user's count, so they need neither the
				// submission-limit re-check nor the lock that guards it. Only a first-time
				// `preview` publish takes the serialized, limit-checked path below.
				$submission_lock = null;

				try {
					if ( 'preview' === $job->post_status && job_manager_user_submission_limit_active() ) {
						// Serialize concurrent first-time publishes by the same user. A
						// `preview` listing is not counted towards the submission limit, so
						// without a lock two racing "continue" requests could each read a
						// stale count and both pass the check below before either publishes.
						// Best-effort: when the lock cannot be held the publish proceeds
						// anyway, protected by the re-read below. When no limit is active
						// there is nothing to protect, and this whole block is skipped.
						$submission_lock = $this->acquire_submission_lock();

						// Re-read the listing. A concurrent "continue" request may have
						// published it while we waited on the lock; its clean_post_cache()
						// ran in that other process, which cannot invalidate this request's
						// in-process object cache — so drop the cached copy first, or the
						// re-read returns the stale `preview` row and the limit check below
						// wrongly counts the already-published listing against the user.
						clean_post_cache( $this->job_id );
						$job = get_post( $this->job_id );

						if ( ! $job instanceof WP_Post || 'preview' !== $job->post_status ) {
							$this->step ++;

							return;
						}

						// Re-validate the submission limit before promoting a listing for the
						// first time. A `preview` listing is not yet counted, so the page-load
						// check in WP_Job_Manager_Shortcodes::handle_redirects() is not enough
						// on its own.
						if ( ! job_manager_user_can_submit_job_listing() ) {
							$this->add_error( __( 'You have reached the listing limit for your account and cannot publish this listing.', 'wp-job-manager' ) );

							return;
						}
					}

					// Reset expiry.
					delete_post_meta( $job->ID, '_job_expires' );

					// Update job listing.
					$update_job                = [];
					$update_job['ID']          = $job->ID;
					$update_job['post_status'] = apply_filters( 'submit_job_post_status', get_option( 'job_manager_submission_requires_approval' ) ? 'pending' : 'publish', $job );
					$update_job['post_author'] = get_current_user_id();

					$job_schedule_listing_date = get_post_meta( $job->ID, '_job_schedule_listing', true );
					$this->apply_scheduled_date( $update_job, $job_schedule_listing_date );

					wp_update_post( $update_job );
				} finally {
					// The lock spans wp_update_post()'s hooks, any of which may throw or
					// exit; without the finally a leaked lock on a persistent connection
					// would block this user's next publish attempt.
					$this->release_submission_lock( $submission_lock );
				}
			}

			$this->step ++;
		}
	}

	/**
	 * The per-user advisory lock name guarding the submission-limit critical section.
	 *
	 * The single definition of the lock name, so no caller hard-codes the scheme
	 * independently.
	 *
	 * @since 2.4.7
	 *
	 * @return string
	 */
	private function submission_lock_name() {
		global $wpdb;

		$user_id = get_current_user_id();

		// GET_LOCK names are scoped to the whole database server, not the schema. Two
		// unrelated installs sharing a MySQL server (common on shared hosting) or sites
		// in a multisite network would otherwise collide on a shared low user ID and
		// serialize — or, because this fix fails closed, spuriously block — each other's
		// publishes. Namespace by database name + table prefix. md5 keeps the result
		// within MySQL's 64-character lock-name limit regardless of prefix length.
		$scope = md5( $wpdb->dbname . '|' . $wpdb->prefix );

		return 'wpjm_submit_' . $scope . '_' . $user_id;
	}

	/**
	 * Acquires a short-lived per-user advisory lock around the submission-limit check.
	 *
	 * A `preview` listing is not counted towards the limit, so concurrent "continue"
	 * requests could otherwise each pass job_manager_user_can_submit_job_listing() with a
	 * stale count and all publish. Serializing the critical section per user closes that
	 * race.
	 *
	 * Best-effort: on any failure — a backend without GET_LOCK (e.g. the SQLite
	 * integration), a timeout behind a slow concurrent publish, or a transient database
	 * error — this returns null and the caller proceeds without the lock, protected by
	 * its re-read of the listing's status. Refusing to publish here would trade a narrow,
	 * self-limiting race (a user briefly exceeding their own listing quota) for a
	 * user-facing availability failure, which is the worse of the two.
	 *
	 * GET_LOCK is session-scoped, so this assumes acquire, publish and release all run on
	 * the same database connection within the request — true for a standard single-server
	 * $wpdb. Under connection-splitting drivers (HyperDB/LudicrousDB) the read may land on
	 * a replica; the lock then degrades to best-effort and the publish still proceeds.
	 *
	 * @since 2.4.7
	 *
	 * @return string|null The held lock name, or null when no lock is held.
	 */
	protected function acquire_submission_lock() {
		global $wpdb;

		$lock_name = $this->submission_lock_name();

		// GET_LOCK returns 1 on success, 0 on timeout and NULL on error. Only an exact '1'
		// counts as held: the SQLite integration, which has no GET_LOCK, translates the
		// statement to a truthy expression and returns '1=1' with no error, so a loose
		// truthy check would treat an unheld lock as held. Any other result — timeout,
		// error, or that SQLite sentinel — yields null and the caller proceeds without the
		// lock (best-effort), rather than refusing to publish.
		return '1' === $this->run_get_lock( $lock_name ) ? $lock_name : null;
	}

	/**
	 * Runs the GET_LOCK query and returns its raw result. Isolated so tests can simulate
	 * backends whose GET_LOCK result differs from MySQL's (e.g. the SQLite integration's
	 * '1=1').
	 *
	 * @since 2.4.7
	 *
	 * @param string $lock_name Lock name.
	 * @return string|null Raw GET_LOCK result.
	 */
	protected function run_get_lock( $lock_name ) {
		global $wpdb;

		// The short timeout bounds how long a racing request can pin a PHP worker behind a
		// publish whose hooks run slowly; a loser that times out is caught by the caller's
		// status re-read.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory lock, cannot be cached.
		return $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, 2 ) );
	}

	/**
	 * Releases a lock obtained via acquire_submission_lock().
	 *
	 * @since 2.4.7
	 *
	 * @param string|null $lock_name The lock name, or null when no lock was held.
	 */
	private function release_submission_lock( $lock_name ) {
		if ( empty( $lock_name ) ) {
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory lock, cannot be cached.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
	}

	/**
	 * Output the nonce field on job submission form.
	 */
	public function output_submit_form_nonce_field() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		wp_nonce_field( $this->submit_nonce_action(), '_wpjm_nonce' );
	}

	/**
	 * Check the nonce field on the submit form.
	 */
	public function check_submit_form_nonce_field() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$action = $this->submit_nonce_action();
		if (
			empty( $_REQUEST['_wpjm_nonce'] )
			|| ! wp_verify_nonce( wp_unslash( $_REQUEST['_wpjm_nonce'] ), $action ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce should not be modified.
		) {
			wp_nonce_ays( $action );
			die();
		}
	}

	/**
	 * Build the nonce action string for the submit form.
	 *
	 * Binds the active `form_id` (from `[submit_job_form form_id="..."]`) into the
	 * action so a submitter can't reuse a nonce minted for one form id against a
	 * different posted form id — the field set rendered has to match the field set
	 * validated.
	 *
	 * @since $$next-version$$
	 *
	 * @return string
	 */
	private function submit_nonce_action() {
		$action = 'submit-job-' . $this->job_id;
		if ( $this->current_form_id ) {
			$action .= '-form-' . $this->current_form_id;
		}
		return $action;
	}

	/**
	 * Output the nonce field on job preview form.
	 */
	public function output_preview_form_nonce_field() {
		if ( ! is_user_logged_in() ) {
			return;
		}
		wp_nonce_field( 'preview-job-' . $this->job_id, '_wpjm_nonce' );
	}

	/**
	 * Check the nonce field on the preview form.
	 */
	public function check_preview_form_nonce_field() {
		if ( ! is_user_logged_in() ) {
			return;
		}

		if (
			empty( $_REQUEST['_wpjm_nonce'] )
			|| ! wp_verify_nonce( wp_unslash( $_REQUEST['_wpjm_nonce'] ), 'preview-job-' . $this->job_id ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce should not be modified.
		) {
			wp_nonce_ays( 'preview-job-' . $this->job_id );
			die();
		}
	}

	/**
	 * Displays the final screen after a job listing has been submitted.
	 */
	public function done() {
		get_job_manager_template( 'job-submitted.php', [ 'job' => get_post( $this->job_id ) ] );
	}

	/**
	 * Handles the job submissions before the view is called.
	 */
	public function done_before() {
		delete_post_meta( $this->job_id, '_public_submission' );

		/**
		 * Trigger job submission action.
		 *
		 * @since 1.0.0
		 *
		 * @param int $job_id The job ID.
		 */
		do_action( 'job_manager_job_submitted', $this->job_id );
	}

	/**
	 * Checks if we can resume submission later.
	 *
	 * @return bool
	 */
	protected function can_continue_later() {
		$can_continue_later    = false;
		$job_dashboard_page_id = get_option( 'job_manager_job_dashboard_page_id', false );

		if ( ! $job_dashboard_page_id ) {
			// For now, we're going to block resuming later if no job dashboard page has been set.
			$can_continue_later = false;
		} elseif ( is_user_logged_in() ) {
			// If they're logged in, we can assume they can access the job dashboard to resume later.
			$can_continue_later = true;
		} elseif ( job_manager_user_requires_account() && job_manager_enable_registration() ) {
			// If these are enabled, we know an account will be created on save.
			$can_continue_later = true;
		}

		/**
		 * Override if visitor can resume job submission later.
		 *
		 * @param bool $can_continue_later True if they can resume job later.
		 */
		return apply_filters( 'submit_job_form_can_continue_later', $can_continue_later );
	}

	/**
	 * Send usage tracking event for job submission.
	 *
	 * @param int $post_id Post ID.
	 */
	public function track_job_submission( $post_id ) {
		WP_Job_Manager_Usage_Tracking::track_job_submission(
			$post_id,
			[
				'source'     => 'frontend',
				'old_status' => 'preview',
			]
		);
	}
}

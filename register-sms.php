<?php
/**
 * Plugin Name: Register SMS
 * Plugin URI: https://kakachishvili.com/
 * Description: WooCommerce რეგისტრაციის SMS დადასტურება smsoffice.ge API-ზე.
 * Author:Avtandil Kakachishvili
 * Version:1.0.0
 * Text Domain: register-sms
 */

if ( ! defined( 'ABSPATH' ) ) {
   exit;
}

require_once plugin_dir_path(__FILE__) . 'includes/class-helpers.php';
class Register_SMS {

   const API_KEY = '0ca38103ce2b43ae8d47ddedf9f15e48';
   const SENDER  = 'AgroVerse';     // <-- ჩასვი sender (მაგ: AGROVERSE)

   public static function init() {
      // AJAX - send
      add_action( 'wp_ajax_nopriv_send_sms_code', [ __CLASS__, 'ajax_send_sms_code' ] );
      add_action( 'wp_ajax_send_sms_code',        [ __CLASS__, 'ajax_send_sms_code' ] );

      // AJAX - verify
      add_action( 'wp_ajax_nopriv_verify_sms_code', [ __CLASS__, 'ajax_verify_sms_code' ] );
      add_action( 'wp_ajax_verify_sms_code',        [ __CLASS__, 'ajax_verify_sms_code' ] );

      // JS
      add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_scripts' ] );
   }

   /**
    * ტელეფონის ნორმალიზაცია – 9955XXXXXXXX
    */
   public static function normalize_phone( string $phone ): string {
      $digits = preg_replace( '/\D+/', '', $phone );

      // 00-ით რომ იწყება -> მოვჭრათ
      if ( strpos( $digits, '00' ) === 0 ) {
         $digits = substr( $digits, 2 );
      }

      // 0-ით იწყება და არა 995-ით -> მოვჭრათ 0
      if ( strpos( $digits, '0' ) === 0 && strpos( $digits, '995' ) !== 0 ) {
         $digits = substr( $digits, 1 );
      }

      // თუ 995-ით არ იწყება -> მივაწეროთ
      if ( strpos( $digits, '995' ) !== 0 ) {
         $digits = '995' . $digits;
      }

      return $digits;
   }

   /**
    * AJAX ჰენდლერი: SMS კოდის გაგზავნა
    */
   public static function ajax_send_sms_code() {
      check_ajax_referer( 'send_sms_code', 'nonce' );

      $phone_raw = isset( $_POST['phone'] ) ? sanitize_text_field( $_POST['phone'] ) : '';

      if ( $phone_raw === '' ) {
         wp_send_json_error( [
            'message' => __( 'გთხოვთ ჯერ შეიყვანოთ ტელეფონის ნომერი.', 'customWc' ),
         ] );
      }

      // 1) ნორმალიზაცია Helper-ით
      $phone = Helpers_SMS::normalize_phone( $phone_raw );

      // 2) საათური / დღიური ლიმიტის შემოწმება
      $quota = Helpers_SMS::check_quota_for_phone( $phone );

      if ( ! $quota['allowed'] ) {
         // შეგიძლია reason-ის მიხედვით შეუცვალო ტექსტი
         $msg = __( 'SMS-ის ლიმიტი ამოიწურა, სცადეთ მოგვიანებით', 'customWc' );
         if ( ! empty( $quota['reason'] ) && $quota['reason'] === 'hour_limit' ) {
            $msg = __( 'SMS-ის ლიმიტი ამოიწურა. სცადეთ 1 საათში', 'customWc' );
         } elseif ( ! empty( $quota['reason'] ) && $quota['reason'] === 'day_limit' ) {
            $msg = __( ' SMS-ის ლიმიტი ამოიწურა. სცადეთ 24 საათში', 'customWc' );
         }

         wp_send_json_error( [
            'message'     => $msg,
            'retry_after' => $quota['retry_after'],
         ] );
      }

      // 3) სურვილისამებრ შეგიძლია დატოვო შენი 60წმ lock-იც,
      //    რომ ღილაკზე სპამი ვეღარ დააჭირონ
      $lock_key = 'sms_lock_' . md5( $phone );
      $lock     = get_transient( $lock_key );

      if ( $lock ) {
         $sec_left = max( 1, $lock - time() );
         wp_send_json_error( [
            'message'     => sprintf( __( 'კოდის ხელახლა მიღებას შეძლებთ %d წამში', 'customWc' ), $sec_left ),
            'retry_after' => $sec_left,
         ] );
      }

      // ---------- 6 ნიშნა კოდი ----------
      $code = wp_rand( 100000, 999999 );

      // ---------- smsoffice GET მაგალითით ----------
      $text = sprintf( 'Agroverse რეგისტრაცია. ერთჯერადი კოდი: %s', $code );

      $data  = 'key=' . urlencode( self::API_KEY )
         . '&destination=' . urlencode( $phone )
         . '&sender=' . urlencode( self::SENDER )
         . '&content=' . urlencode( $text )
         . '&urgent=true';

      $url   = 'https://smsoffice.ge/api/v2/send?' . $data;

      $response = wp_remote_get( $url, [
         'timeout' => 8,
      ] );

      if ( is_wp_error( $response ) ) {
         wp_send_json_error( [
            'message' => __( 'ტექნიკური შეცდომა: კოდის გაგზავნა ვერ მოხერხდა. სცადეთ მოგვიანებით', 'customWc' ),
         ] );
      }

      $body = json_decode( wp_remote_retrieve_body( $response ), true );

      // { "Success":bool, "Message":string, ... }
      if ( empty( $body['Success'] ) ) {
         wp_send_json_error( [
            'message' => ! empty( $body['Message'] )
               ? $body['Message']
               : __( 'გაგზავნა ვერ მოხერხდა. სცადეთ მოგვიანებით', 'customWc' ),
         ] );
      }

      // ---------- წარმატება: კოდი 60 წამით ----------
      $code_key = 'sms_code_' . md5( $phone );
      set_transient( $code_key, $code, 60 );
      set_transient( $lock_key, time() + 60, 60 );

      wp_send_json_success( [
         'message' => __( 'ერთჯერადი კოდი გამოგზავნილია', 'customWc' ),
         'expires' => 60,
      ] );
   }


   /**
    * AJAX: SMS კოდის რეალურ დროში გადამოწმება
    */
   /**
    * AJAX: SMS კოდის რეალურ დროში გადამოწმება
    */
   public static function ajax_verify_sms_code() {
      check_ajax_referer( 'send_sms_code', 'nonce' );

      $phone_raw = isset( $_POST['phone'] ) ? sanitize_text_field( $_POST['phone'] ) : '';
      $sms       = isset( $_POST['sms'] )   ? trim( (string) $_POST['sms'] )        : '';

      if ( $phone_raw === '' || $sms === '' ) {
         wp_send_json_error( [
            'type'    => 'empty',
            'message' => __( 'შეიყვანეთ ტელეფონის ნომერი და SMS კოდი.', 'customWc' ),
         ] );
      }

      // ტელეფონის ნორმალიზაცია – ზუსტად ისე, როგორც გაგზავნისას
      $normalized_phone = self::normalize_phone( $phone_raw );
      $code_key         = 'sms_code_' . md5( $normalized_phone );
      $storedCode       = get_transient( $code_key );

      if ( ! $storedCode ) {
         wp_send_json_error( [
            'type'    => 'expired',
            'message' => __( 'კოდს ვადა უკვე გაუვიდა. გთხოვთ, კოდი ხელახლა გააგზავნოთ.', 'customWc' ),
         ] );
      }

      if ( $sms != $storedCode ) {
         wp_send_json_error( [
            'type'    => 'invalid',
            'message' => __( 'SMS კოდი არასწორია. გთხოვთ, სცადოთ კიდევ.', 'customWc' ),
         ] );
      }

      // წარმატება → დავიმახსოვროთ, რომ ეს ნომერი უკვე დადასტურებულია
      $verified_key = 'sms_verified_' . md5( $normalized_phone );
      // 15 წუთით ეყოს (შეგიძლია შეცვალო)
      set_transient( $verified_key, 1, 15 * MINUTE_IN_SECONDS );

      wp_send_json_success( [
         'message' => __( 'SMS კოდი დადასტურებულია.', 'customWc' ),
      ] );
   }


   /**
    * JS ფაილის დაქაჩვა
    */
   public static function enqueue_scripts() {
      if ( is_user_logged_in() ) {
         return;
      }

      // CSS
      wp_enqueue_style(
         'register-sms-css',
         plugin_dir_url( __FILE__ ) . 'assets/register-sms.css',
         [],
         '1.0.0'
      );

      wp_enqueue_script(
         'register-sms-js',
         plugin_dir_url( __FILE__ ) . 'assets/register-sms.js',
         [ 'jquery' ],
         '1.0.0',
         true
      );


      wp_localize_script( 'register-sms-js', 'SmsReg', [
         'ajax_url' => admin_url( 'admin-ajax.php' ),
         'nonce'    => wp_create_nonce( 'send_sms_code' ),
         'labels'   => [
            'send'           => __( 'კოდის მიღება', 'customWc' ),
            'sending'        => __( 'იგზავნება…', 'customWc' ),
            'sent'           => __( 'კოდი წარმატებით გაიგზავნა.', 'customWc' ),
            'resend'         => __( 'კოდის მიღება', 'customWc' ),
            'resend_in'      => __( 'კოდის ვადა %s წმ', 'customWc' ),
            'phone_required' => __( 'გთხოვთ ჯერ შეიყვანოთ ტელეფონის ნომერი.', 'customWc' ),
            'error'          => __( 'ტექნიკური შეცდომა. სცადეთ მოგვიანებით.', 'customWc' ),
            'verified'       => __( 'კოდი დადასტურებულია ', 'customWc' ),
         ],
      ] );
   }
}

Register_SMS::init();


add_filter('plugin_row_meta', function ($links, $file) {

   if ($file === plugin_basename(__FILE__)) {

      $dev_docs  = 'https://kakachishvili.com/wp-content/uploads/2025/11/register_sms_developer.pdf';
      $limit_docs = 'https://kakachishvili.com/wp-content/uploads/2025/11/register_sms_limits.pdf';

      $links[] = '<a href="' . esc_url($dev_docs) . '" target="_blank" rel="noopener">'
         . esc_html__('Developer Docs', 'register-sms') . '</a>';

      $links[] = '<a href="' . esc_url($limit_docs) . '" target="_blank" rel="noopener">'
         . esc_html__('Limits Docs', 'register-sms') . '</a>';
   }

   return $links;

}, 10, 2);
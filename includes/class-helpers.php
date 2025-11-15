<?php
/**
 * includes/class-helpers.php
 * SMS Register – Helper functions (normalize phone, SMS limits)
 */

if ( ! defined( 'ABSPATH' ) ) {
   exit;
}

class Helpers_SMS {

   /**
    * ტელეფონის ნორმალიზაცია  → 9955XXXXXXXX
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
    * SMS ლიმიტები:
    *  - 1 საათში 5 SMS
    *  - 24 საათში 10 SMS
    *
    * ინახება timestamps მასივი transient-ში:
    *   sms_history_{md5(phone)} => [ts1, ts2, ts3 ...]
    */
   public static function check_quota_for_phone( string $phone ): array {

      //      სატესტო if
//      if ( self::is_testing_mode() ) {
//         return [
//            'allowed' => true,
//            'reason'  => '',
//            'retry_after' => 0
//         ];
//      }
      //      სატესტო if end

      $key     = 'sms_history_' . md5( $phone );
      $history = get_transient( $key );

      if ( ! is_array( $history ) ) {
         $history = [];
      }

      $now      = time();
      $hourAgo  = $now - HOUR_IN_SECONDS;
      $dayAgo   = $now - DAY_IN_SECONDS;

      $lastHour = [];
      $lastDay  = [];

      // გავფილტროთ ძველი ჩანაწერები
      foreach ( $history as $ts ) {
         if ( $ts >= $dayAgo ) {
            $lastDay[] = $ts;

            if ( $ts >= $hourAgo ) {
               $lastHour[] = $ts;
            }
         }
      }

      // ლიმიტები
      $maxPerHour = 5;
      $maxPerDay  = 10;

      // --- 24 საათის ლიმიტი ---
      if ( count( $lastDay ) >= $maxPerDay ) {
         sort( $lastDay );
         $oldest   = $lastDay[0];
         $waitSec  = max( 1, ( $oldest + DAY_IN_SECONDS ) - $now );

         return [
            'allowed'     => false,
            'retry_after' => $waitSec,
            'reason'      => 'day_limit',
         ];
      }

      // --- 1 საათის ლიმიტი ---
      if ( count( $lastHour ) >= $maxPerHour ) {
         sort( $lastHour );
         $oldest   = $lastHour[0];
         $waitSec  = max( 1, ( $oldest + HOUR_IN_SECONDS ) - $now );

         return [
            'allowed'     => false,
            'retry_after' => $waitSec,
            'reason'      => 'hour_limit',
         ];
      }

      // ლიმიტი OK → დავამატოთ timestamp
      $lastDay[] = $now;

      set_transient( $key, $lastDay, DAY_IN_SECONDS );

      return [
         'allowed'     => true,
         'retry_after' => 0,
         'reason'      => '',
      ];
   }

//   სატესტოდ
//   public static function is_testing_mode() {
//      return true; // ← როცა ტესტი გინდა
//   }
}
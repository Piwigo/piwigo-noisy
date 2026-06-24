<?php
/*
Plugin Name: noisy
Version: 16.a
Description: specific for medianlg.piwigo.com
Plugin URI: http://piwigo.org/ext/extension_view.php?eid=
Author: plg
Author URI: https://piwigo.com
*/

defined('PHPWG_ROOT_PATH') or die('Hacking attempt!');

// +-----------------------------------------------------------------------+
// | Hooks                                                                 |
// +-----------------------------------------------------------------------+

add_event_handler('init', 'noisy_init');
function noisy_init()
{
  global $conf, $logger;

  $user_ids = conf_get_param('noisy_user_ids_to_notify', array());
  if (empty($user_ids))
  {
    return;
  }

  $last_check = conf_get_param('noisy_last_check', '2026-06-24 12:00:00');
  if (strtotime($last_check) > strtotime(conf_get_param('noisy_period_minutes', 5).' minutes ago'))
  {
    return;
  }

  $query = '
SELECT 
    '.$conf['user_fields']['id'].' AS id,
    '.$conf['user_fields']['email'].' AS email
  FROM '.USERS_TABLE.'
  WHERE '.$conf['user_fields']['id'].' IN ('.implode(',',$user_ids).')
    AND `'.$conf['user_fields']['email'].'` IS NOT NULL
;';
  $email_of_user = query2array($query, 'id', 'email');

  if (empty($email_of_user))
  {
    $logger->info(__FUNCTION__.' provided user_ids in conf.noisy_user_ids_to_notify match no user with email address');
    return;
  }

  $exec_id = pwg_unique_exec_begins('noisy_running');
  if (false === $exec_id)
  {
    return;
  }

  // do the actual work
  $query = '
SELECT
    id,
    date_available
  FROM '.IMAGES_TABLE.'
  WHERE id > '.conf_get_param('noisy_last_notified_id', 0).'
  ORDER BY id ASC
;';
  $new_images = query2array($query);

  if (count($new_images) > 0)
  {
    set_make_full_url();
    $url_calendar = duplicate_index_url(
      array(
        'chronology_field' => 'posted',
        'chronology_style' => 'monthly',
        'chronology_view' => 'calendar',
      )
    );
    unset_make_full_url();

    $first_new_image_date = $new_images[0]['date_available'];
    $age_in_minutes = floor((time() - strtotime($first_new_image_date))/60);

    $content = 
count($new_images).' photo(s) ajoutée(s) dans les '.$age_in_minutes.' dernière(s) minute(s).

Voir le calendrier des ajouts sur '.$url_calendar;

    $subject = '[Piwigo] Ajouts de photos sur la galerie';

    include_once(PHPWG_ROOT_PATH.'include/functions_mail.inc.php');

    foreach ($email_of_user as $user_id => $email_address)
    {
      $logger->info(__FUNCTION__.' user #'.$user_id.' (email='.$email_address.') gets notified about '.count($new_images).' new photos since '.$last_check);

      pwg_mail(
        $email_address,
        array(
          'subject' => $subject,
          'content' => $content,
          'content_format' => 'text/plain',
        )
      );
    }

    conf_update_param('noisy_last_notified_id', $new_images[array_key_last($new_images)]['id']);
  }
  else
  {
    $logger->info(__FUNCTION__.' no new photos');
  }
  
  //set time last action taken on photos
  conf_update_param('noisy_last_check', date('Y-m-d H:i:s'));

  pwg_unique_exec_ends('noisy_running', $exec_id);
}

?>

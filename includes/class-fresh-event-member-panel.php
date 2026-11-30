<?php
defined('ABSPATH') || exit;
/** Native WooCommerce product editor is the only administrative event editor. */
final class Fresh_Event_Member_Panel {
    public static function boot(): void {add_action('arc_member_panel_events',[self::class,'render']);add_action('admin_post_fe_member_event_create',[self::class,'create']);}
    private static function guard(int $uid): void {if(!get_userdata($uid)||!current_user_can('manage_options')||!current_user_can('manage_woocommerce')||!current_user_can('edit_user',$uid)||!current_user_can('edit_products'))wp_die('Nedostatečné oprávnění.','',['response'=>403]);}
    public static function render(int $uid): void {
        self::guard($uid);$profiles=Fresh_Event_Organizers::get_for_user($uid);echo '<h3>Organizátorské profily</h3>';
        foreach($profiles as $p)echo '<p><a href="'.esc_url(get_edit_post_link($p->ID,'raw')).'">'.esc_html($p->post_title).'</a></p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="fe_member_event_create"><input type="hidden" name="user_id" value="'.$uid.'">';wp_nonce_field('fe_member_event_'.$uid);echo '<label>Název <input name="title" required maxlength="180"></label> <label>Profil organizátora <select name="profile"><option value="0">Doplnit později</option>';foreach($profiles as $p)echo '<option value="'.$p->ID.'">'.esc_html($p->post_title).'</option>';echo '</select></label> <button class="button button-primary">Vytvořit koncept jménem člena</button></form><h3>Události člena</h3>';
        $page=max(1,absint($_GET['events_page']??1));$q=new WP_Query(['post_type'=>'product','post_status'=>['publish','pending','draft','private'],'author'=>$uid,'meta_query'=>[['key'=>'_fresh_event_enabled','value'=>'yes']],'posts_per_page'=>20,'paged'=>$page]);echo '<table class="widefat striped"><thead><tr><th>Událost</th><th>Stav</th><th>Cena</th><th>Účastníci / finance</th></tr></thead><tbody>';
        foreach($q->posts as $p){$product=wc_get_product($p->ID);echo '<tr><td><a href="'.esc_url(get_edit_post_link($p->ID,'raw')).'">'.esc_html($p->post_title).'</a></td><td>'.esc_html($p->post_status).'</td><td>'.($product?wp_kses_post($product->get_price_html()):'—').'</td><td><a href="'.esc_url(admin_url('admin.php?page=fresh-event-attendees&event_id='.$p->ID)).'">Účastníci</a> · <a href="'.esc_url(admin_url('admin.php?page=fresh-event-payouts')).'">Vyúčtování</a></td></tr>';}echo '</tbody></table>';
        if($page>1)echo '<a class="button" href="'.esc_url(add_query_arg('events_page',$page-1,ARC_Member_Panel::url($uid,'events'))).'">Předchozí</a> ';if($q->max_num_pages>$page)echo '<a class="button" href="'.esc_url(add_query_arg('events_page',$page+1,ARC_Member_Panel::url($uid,'events'))).'">Další</a>';
        global $wpdb;$t=$wpdb->prefix.'fresh_event_tickets';$at=$wpdb->prefix.'fresh_event_attendees';$tp=max(1,absint($_GET['tickets_page']??1));$tickets=$wpdb->get_results($wpdb->prepare("SELECT t.*,a.first_name,a.last_name FROM {$t} t INNER JOIN {$at} a ON a.id=t.attendee_id WHERE a.user_id=%d ORDER BY t.created_at DESC LIMIT 20 OFFSET %d",$uid,($tp-1)*20));
        echo '<h3>Vstupenky člena</h3><table class="widefat striped"><thead><tr><th>Událost</th><th>Účastník</th><th>Stav</th></tr></thead><tbody>';foreach($tickets as $ticket)echo '<tr><td>'.esc_html(get_the_title($ticket->event_id)).'</td><td>'.esc_html(trim($ticket->first_name.' '.$ticket->last_name)).'</td><td>'.esc_html(Fresh_Event_Helpers::status_label($ticket->status)).'</td></tr>';echo '</tbody></table>';if($tp>1)echo '<a class="button" href="'.esc_url(add_query_arg('tickets_page',$tp-1,ARC_Member_Panel::url($uid,'events'))).'">Předchozí</a> ';if(count($tickets)===20)echo '<a class="button" href="'.esc_url(add_query_arg('tickets_page',$tp+1,ARC_Member_Panel::url($uid,'events'))).'">Další</a>';

    }
    public static function create(): void {
        $uid=absint($_POST['user_id']??0);self::guard($uid);check_admin_referer('fe_member_event_'.$uid);$title=mb_substr(sanitize_text_field(wp_unslash($_POST['title']??'')),0,180);$profile=absint($_POST['profile']??0);
        if(!$title||($profile&&(get_post_type($profile)!==Fresh_Event_Organizers::POST_TYPE||(int)get_post_field('post_author',$profile)!==$uid)))wp_die('Neplatný název nebo organizátor.','',['response'=>400]);
        $id=wp_insert_post(['post_type'=>'product','post_status'=>'draft','post_author'=>$uid,'post_title'=>$title],true);if(is_wp_error($id)||!$id)wp_die('Koncept se nepodařilo vytvořit.');
        wp_set_object_terms($id,'simple','product_type');$p=new WC_Product_Simple($id);$p->set_virtual(true);$p->save();update_post_meta($id,'_fresh_event_enabled','yes');update_post_meta($id,'_fresh_event_organizer_id',$uid);if($profile)update_post_meta($id,'_fresh_event_organizer_profile_id',$profile);
        wp_safe_redirect(get_edit_post_link($id,'raw')?:ARC_Member_Panel::url($uid,'events'));exit;
    }
}

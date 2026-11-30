<?php
defined( 'ABSPATH' ) || exit;

final class Fresh_Event_Payouts {
	public static function init(): void {
		add_action( 'admin_post_fresh_event_request_payout', array( __CLASS__, 'request' ) );
		add_action( 'admin_post_fresh_event_update_payout', array( __CLASS__, 'update' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ), 31 );
	}

	public static function table(): string { global $wpdb; return $wpdb->prefix . 'fresh_event_payouts'; }

	public static function reserved_for_event( int $event_id ): float {
		global $wpdb; $table=self::table();
		return (float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$table} WHERE event_id=%d AND status IN ('pending','approved','paid')",$event_id));
	}

	public static function available_for_event( int $event_id ): float {
		$finance=Fresh_Event_Commissions::event_financials($event_id);
		return max(0,(float)$finance['organizer']-self::reserved_for_event($event_id));
	}

	public static function request(): void {
		if(!is_user_logged_in())wp_die(esc_html__('Pro výplatu se přihlaste.','fresh-event'));
		$event_id=absint($_POST['event_id']??0); check_admin_referer('fresh_event_request_payout_'.$event_id);
		if(!$event_id || !Fresh_Event_Helpers::can_manage_event($event_id,get_current_user_id()))wp_die(esc_html__('Tento event nemůžete spravovat.','fresh-event'));
		$available=self::available_for_event($event_id); $amount=max(0,(float)wc_format_decimal(wp_unslash($_POST['amount']??0)));
		if($amount<=0 || $amount>$available+0.001){wc_add_notice(__('Požadovaná částka není k dispozici.','fresh-event'),'error');wp_safe_redirect(wc_get_account_endpoint_url('moje-eventy'));exit;}
		global $wpdb; $now=current_time('mysql',true); $organizer=(int)get_post_meta($event_id,'_fresh_event_organizer_id',true) ?: (int)get_post_field('post_author',$event_id);
		$wpdb->insert(self::table(),['organizer_user_id'=>$organizer,'event_id'=>$event_id,'amount'=>$amount,'currency'=>get_woocommerce_currency(),'status'=>'pending','user_note'=>sanitize_textarea_field(wp_unslash($_POST['note']??'')),'admin_note'=>'','created_at'=>$now,'updated_at'=>$now],['%d','%d','%f','%s','%s','%s','%s','%s','%s']);
		wc_add_notice(__('Žádost o vyúčtování byla odeslána.','fresh-event'),'success'); wp_safe_redirect(wc_get_account_endpoint_url('moje-eventy')); exit;
	}

	public static function update(): void {
		if(!current_user_can('manage_woocommerce'))wp_die(esc_html__('Nemáte oprávnění.','fresh-event'));
		$id=absint($_POST['payout_id']??0); check_admin_referer('fresh_event_update_payout_'.$id); $status=sanitize_key($_POST['status']??'');
		if(!in_array($status,['approved','paid','rejected'],true))wp_die(esc_html__('Neplatný stav.','fresh-event'));
		global $wpdb; $data=['status'=>$status,'admin_note'=>sanitize_textarea_field(wp_unslash($_POST['admin_note']??'')),'updated_at'=>current_time('mysql',true)]; $formats=['%s','%s','%s'];
		if('paid'===$status){$data['paid_at']=current_time('mysql',true);$formats[]='%s';}
		$wpdb->update(self::table(),$data,['id'=>$id],$formats,['%d']); wp_safe_redirect(admin_url('admin.php?page=fresh-event-payouts'));exit;
	}

	public static function render_account(): void {
		global $wpdb; $uid=get_current_user_id();
		$events=get_posts(['post_type'=>'product','post_status'=>['publish','pending','draft','private'],'posts_per_page'=>100,'author'=>$uid,'meta_key'=>'_fresh_event_enabled','meta_value'=>'yes','fields'=>'ids']);
		$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM ".self::table()." WHERE organizer_user_id=%d ORDER BY created_at DESC LIMIT 100",$uid));
		echo '<section class="fresh-event-payouts"><h3>'.esc_html__('Vyúčtování eventů','fresh-event').'</h3><p>'.esc_html__('K výplatě lze požádat pouze částku již vzniklou z uhrazených registrací. Čekající a schválené žádosti jsou rezervované.','fresh-event').'</p>';
		foreach($events as $event_id){$available=self::available_for_event((int)$event_id);if($available<=0)continue;echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="margin:12px 0;padding:16px;border:1px solid #ddd;border-radius:12px"><input type="hidden" name="action" value="fresh_event_request_payout"><input type="hidden" name="event_id" value="'.esc_attr($event_id).'">';wp_nonce_field('fresh_event_request_payout_'.$event_id);echo '<strong>'.esc_html(get_the_title($event_id)).'</strong> · '.wp_kses_post(sprintf(__('K dispozici: %s','fresh-event'),wc_price($available))).'<div><input type="number" name="amount" min="0.01" max="'.esc_attr($available).'" step="0.01" value="'.esc_attr($available).'" required> <input type="text" name="note" placeholder="'.esc_attr__('Poznámka k vyúčtování','fresh-event').'"> <button class="button">'.esc_html__('Požádat o výplatu','fresh-event').'</button></div></form>';}
		if($rows){echo '<table class="shop_table"><thead><tr><th>'.esc_html__('Event','fresh-event').'</th><th>'.esc_html__('Částka','fresh-event').'</th><th>'.esc_html__('Stav','fresh-event').'</th><th>'.esc_html__('Datum','fresh-event').'</th></tr></thead><tbody>';foreach($rows as $row){echo '<tr><td>'.esc_html(get_the_title($row->event_id)).'</td><td>'.wp_kses_post(wc_price($row->amount,['currency'=>$row->currency])).'</td><td>'.esc_html(self::status_label($row->status)).'</td><td>'.esc_html(get_date_from_gmt($row->created_at,get_option('date_format'))).'</td></tr>';}echo '</tbody></table>';}
		echo '</section>';
	}

	public static function admin_menu(): void { add_submenu_page('woocommerce',__('Vyúčtování eventů','fresh-event'),__('Vyúčtování eventů','fresh-event'),'manage_woocommerce','fresh-event-payouts',[__CLASS__,'render_admin']); }
	public static function render_admin(): void {
		if(!current_user_can('manage_woocommerce'))return; global $wpdb; $rows=$wpdb->get_results("SELECT * FROM ".self::table()." ORDER BY created_at DESC LIMIT 500");
		echo '<div class="wrap"><h1>'.esc_html__('Vyúčtování organizátorů','fresh-event').'</h1><table class="widefat striped"><thead><tr><th>ID</th><th>'.esc_html__('Organizátor','fresh-event').'</th><th>'.esc_html__('Event','fresh-event').'</th><th>'.esc_html__('Částka','fresh-event').'</th><th>'.esc_html__('Stav','fresh-event').'</th><th>'.esc_html__('Akce','fresh-event').'</th></tr></thead><tbody>';
		foreach($rows as $row){$user=get_userdata($row->organizer_user_id);echo '<tr><td>#'.esc_html($row->id).'</td><td>'.esc_html($user?$user->display_name:'#'.$row->organizer_user_id).'</td><td>'.esc_html(get_the_title($row->event_id)).'</td><td>'.wp_kses_post(wc_price($row->amount,['currency'=>$row->currency])).'</td><td>'.esc_html(self::status_label($row->status)).'</td><td><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="fresh_event_update_payout"><input type="hidden" name="payout_id" value="'.esc_attr($row->id).'">';wp_nonce_field('fresh_event_update_payout_'.$row->id);echo '<select name="status"><option value="approved">'.esc_html__('Schválit','fresh-event').'</option><option value="paid">'.esc_html__('Označit vyplaceno','fresh-event').'</option><option value="rejected">'.esc_html__('Zamítnout','fresh-event').'</option></select> <input type="text" name="admin_note" value="'.esc_attr($row->admin_note).'" placeholder="'.esc_attr__('Poznámka','fresh-event').'"> <button class="button">'.esc_html__('Uložit','fresh-event').'</button></form></td></tr>';}
		echo '</tbody></table></div>';
	}
	private static function status_label(string $status): string {return ['pending'=>__('Čeká','fresh-event'),'approved'=>__('Schváleno','fresh-event'),'paid'=>__('Vyplaceno','fresh-event'),'rejected'=>__('Zamítnuto','fresh-event')][$status]??$status;}
}

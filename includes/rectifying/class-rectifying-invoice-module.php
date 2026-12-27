<?php
/** Native WooCommerce refund-backed rectifying invoices. */
declare(strict_types=1);
if ( ! defined( 'ABSPATH' ) ) { exit; }

use Digitalizat360\Settings\ToolkitSettings;

final class D360_Rectifying_Repository {
	private wpdb $db;
	private string $documents;
	private string $counters;
	public function __construct() { global $wpdb; $this->db=$wpdb; $this->documents=$wpdb->prefix.'d360_rectifying_documents'; $this->counters=$wpdb->prefix.'d360_rectifying_counters'; }
	/**
	 * Creates or updates the credit note tables with dbDelta() (one column per line).
	 * The schema version is only saved when both tables exist afterwards.
	 */
	public function install(): bool {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $this->db->get_charset_collate();
		$documents_sql = "CREATE TABLE {$this->documents} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  refund_id bigint(20) unsigned NOT NULL,
  order_id bigint(20) unsigned NOT NULL,
  number varchar(64) NOT NULL,
  sequence_no bigint(20) unsigned NOT NULL,
  series_key varchar(64) NOT NULL,
  issued_at datetime NOT NULL,
  original_number varchar(128) NOT NULL,
  original_date date NOT NULL,
  original_type varchar(24) NOT NULL,
  rectification_type varchar(2) NOT NULL,
  reason text NOT NULL,
  scope varchar(16) NOT NULL,
  origin varchar(24) NOT NULL,
  currency varchar(8) NOT NULL,
  base_total decimal(20,6) NOT NULL,
  tax_total decimal(20,6) NOT NULL,
  surcharge_total decimal(20,6) NOT NULL,
  grand_total decimal(20,6) NOT NULL,
  refund_method varchar(128) NOT NULL,
  snapshot longtext NOT NULL,
  pdf_path text NOT NULL,
  status varchar(24) NOT NULL,
  created_by bigint(20) unsigned NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY refund_id (refund_id),
  UNIQUE KEY number (number),
  KEY order_id (order_id),
  KEY issued_at (issued_at)
) {$charset};";
		$counters_sql = "CREATE TABLE {$this->counters} (
  series_key varchar(64) NOT NULL,
  current_number bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (series_key)
) {$charset};";
		dbDelta( $documents_sql );
		dbDelta( $counters_sql );
		if ( ! $this->table_exists( $this->documents ) || ! $this->table_exists( $this->counters ) ) {
			return false;
		}
		update_option( 'd360_rectifying_schema_version', '1', false );
		return true;
	}

	private function table_exists( string $table ): bool {
		return $table === $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $table ) ) );
	}

	public function maybe_install(): void {
		if ( '1' !== (string) get_option( 'd360_rectifying_schema_version', '' ) ) {
			$this->install();
		}
	}
	public function by_refund(int $refund_id): ?array { $row=$this->db->get_row($this->db->prepare("SELECT * FROM %i WHERE refund_id=%d",$this->documents,$refund_id),ARRAY_A); return is_array($row)?$row:null; }
	public function by_id(int $id): ?array { $row=$this->db->get_row($this->db->prepare("SELECT * FROM %i WHERE id=%d",$this->documents,$id),ARRAY_A); return is_array($row)?$row:null; }
	public function issue(array $data,int $initial): array {
		$this->db->query('START TRANSACTION');
		try {
			$existing=$this->by_refund((int)$data['refund_id']); if($existing){$this->db->query('ROLLBACK');return $existing;}
			$this->db->query($this->db->prepare("INSERT IGNORE INTO %i (series_key,current_number) VALUES (%s,%d)",$this->counters,$data['series_key'],max(0,$initial-1)));
			$current=(int)$this->db->get_var($this->db->prepare("SELECT current_number FROM %i WHERE series_key=%s FOR UPDATE",$this->counters,$data['series_key'])); $sequence=$current+1;
			$this->db->update($this->counters,array('current_number'=>$sequence),array('series_key'=>$data['series_key']),array('%d'),array('%s'));
			$data['sequence_no']=$sequence; $data['number']=sprintf('%s%04d%s',$data['prefix'],$sequence,$data['suffix']); unset($data['prefix'],$data['suffix']);
			$formats=array('%d','%d','%s','%d','%s','%s','%s','%s','%s','%s','%s','%s','%s','%s','%f','%f','%f','%f','%s','%s','%s','%s','%d','%s');
			if(false===$this->db->insert($this->documents,$data,$formats))throw new RuntimeException('No se pudo registrar la factura rectificativa.');
			$id=(int)$this->db->insert_id; $this->db->query('COMMIT'); return $this->by_id($id)??array();
		} catch(Throwable $e){$this->db->query('ROLLBACK');$existing=$this->by_refund((int)$data['refund_id']);if($existing)return $existing;throw $e;}
	}
	public function set_pdf(int $id,string $path): void {$this->db->update($this->documents,array('pdf_path'=>$path),array('id'=>$id),array('%s'),array('%d'));}
	public function list(array $filters=array()): array { $where=array('1=1');$args=array(); foreach(array('order_id'=>'%d','refund_id'=>'%d') as $key=>$format){if(!empty($filters[$key])){$where[]="$key=$format";$args[]=(int)$filters[$key];}} if(!empty($filters['number'])){$where[]='number LIKE %s';$args[]='%'.$this->db->esc_like((string)$filters['number']).'%';} if(!empty($filters['original'])){$where[]='original_number LIKE %s';$args[]='%'.$this->db->esc_like((string)$filters['original']).'%';} if(!empty($filters['scope'])){$where[]='scope=%s';$args[]=$filters['scope'];} if(!empty($filters['month'])&&preg_match('/^\d{4}-\d{2}$/',(string)$filters['month'])){$where[]='issued_at >= %s AND issued_at < DATE_ADD(%s,INTERVAL 1 MONTH)';$args[]=$filters['month'].'-01 00:00:00';$args[]=$filters['month'].'-01 00:00:00';} $sql="SELECT * FROM %i WHERE ".implode(' AND ',$where).' ORDER BY issued_at DESC,id DESC';array_unshift($args,$this->documents);$rows=$this->db->get_results($this->db->prepare($sql,...$args),ARRAY_A);$rows=is_array($rows)?$rows:array();if(!empty($filters['customer'])){$needle=remove_accents(strtolower((string)$filters['customer']));$rows=array_values(array_filter($rows,static function($row)use($needle){$snapshot=json_decode((string)$row['snapshot'],true)?:array();$haystack=remove_accents(strtolower((string)($snapshot['customer']['name']??'').' '.(string)($snapshot['customer']['email']??'')));return false!==strpos($haystack,$needle);}));}return $rows; }
}

final class D360_Rectifying_Pdf {
	/** Blocks direct web access to the folders that hold credit note PDFs; they are only served through the plugin after a permission check. */
	public static function protect(string $dir): void {
		if(!is_dir($dir))return;
		$htaccess=trailingslashit($dir).'.htaccess';
		if(!is_file($htaccess))file_put_contents($htaccess,"Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",LOCK_EX);
		$index=trailingslashit($dir).'index.php';
		if(!is_file($index))file_put_contents($index,"<?php\n// Silence is golden.\n",LOCK_EX);
	}
	public function create(array $document,array $snapshot): string {
		$uploads=wp_upload_dir();if(!empty($uploads['error']))throw new RuntimeException(esc_html((string)$uploads['error']));$base=trailingslashit($uploads['basedir']).'digitalizat360';$dir=$base.'/rectifying/'.gmdate('Y',strtotime($document['issued_at']));wp_mkdir_p($dir);self::protect($base);self::protect($base.'/rectifying');self::protect($dir);if(!is_dir($dir)||!wp_is_writable($dir))throw new RuntimeException('No se puede escribir el PDF rectificativo.');
		if(!empty($document['pdf_path'])&&is_file((string)$document['pdf_path']))return (string)$document['pdf_path'];$path=trailingslashit($dir).sanitize_file_name($document['number']).'-'.wp_generate_password(20,false,false).'.pdf';$fiscal=apply_filters('d360_rectifying_pdf_fiscal',null,$document);$fiscal=is_array($fiscal)&&!empty($fiscal['qr_url'])?$fiscal:null;$lines=$this->lines($document,$snapshot,$fiscal);$matrix=null;if($fiscal&&class_exists('\\Digitalizat360\\Integrations\\Verifactu\\VerifactuQrSvgGenerator')){try{$matrix=(new \Digitalizat360\Integrations\Verifactu\VerifactuQrSvgGenerator())->matrix((string)$fiscal['qr_url']);}catch(Throwable $e){$matrix=null;}}$pdf=$this->render($lines,$matrix);if(false===file_put_contents($path,$pdf,LOCK_EX))throw new RuntimeException('No se pudo guardar el PDF rectificativo.');return $path;
	}
	private function lines(array $d,array $s,?array $fiscal=null): array { $issuer=$s['issuer']??array();$lines=array((string)($issuer['name']??get_bloginfo('name')),'NIF emisor: '.(string)($issuer['tax_id']??''),'Domicilio emisor: '.(string)($issuer['address']??''),'Logotipo configurado: '.(!empty($issuer['logo'])?'si':'no'),'FACTURA RECTIFICATIVA',(string)$d['number'],'Fecha de expedicion: '.$d['issued_at'],'Documento rectificado: '.$d['original_number'].' ('.$d['original_date'].')','Pedido: #'.$d['order_id'].' | Reembolso: #'.$d['refund_id'],'Rectificacion: '.strtoupper($d['scope']).' | Metodo: diferencias','Tipo fiscal: '.$d['rectification_type'].($fiscal?' | Registro VERI*FACTU':' (sin envio VERI*FACTU)'),'Causa: '.$d['reason'],'Cliente: '.($s['customer']['name']??'').' | NIF: '.($s['customer']['tax_id']??''),'Metodo de reembolso: '.$d['refund_method']);if(!empty($s['coupons']))$lines[]='Cupones de la operacion original: '.implode(', ',$s['coupons']);$lines[]='';$lines[]='CONCEPTOS RECTIFICADOS'; foreach($s['items'] as $item)$lines[]=sprintf('%s | Cant. %s | Base %s | IVA %s | Total %s',$item['name'],$item['quantity'],$item['base'],$item['tax'],$item['total']);$lines[]='';foreach($s['taxes'] as $tax)$lines[]=sprintf('IVA %s%% | Base %s | Cuota %s',$tax['rate'],$tax['base'],$tax['tax']);if((float)$d['surcharge_total']!==0.0)$lines[]='Recargo de equivalencia rectificado: '.$d['surcharge_total'];$lines[]='Base rectificada: '.$d['base_total'].' '.$d['currency'];$lines[]='IVA rectificado: '.$d['tax_total'].' '.$d['currency'];$lines[]='TOTAL DEVUELTO: '.$d['grand_total'].' '.$d['currency'];$lines[]='Este documento rectifica '.($d['scope']==='total'?'totalmente':'parcialmente').' la factura indicada, sin sustituirla ni renumerarla.';if($fiscal){$lines[]='';$lines[]='QR tributario:';$lines[]='VERI*FACTU · Factura verificable en la sede electronica de la AEAT';if(!empty($fiscal['test']))$lines[]='ENTORNO DE PRUEBAS AEAT';}return $lines; }
	private function render(array $lines,?array $matrix=null): string { $pages=array_chunk($lines,$matrix?34:44);$last=count($pages)-1;$objects=array();$objects[1]='<< /Type /Catalog /Pages 2 0 R >>';$kids=array();$objects[3]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';$n=4;foreach($pages as $page){$page_id=$n++;$content_id=$n++;$kids[]=$page_id.' 0 R';$commands="BT\n/F1 10 Tf\n50 790 Td\n";foreach($page as $i=>$line){if($i>0)$commands.="0 -16 Td\n";$commands.='('.$this->pdf_text((string)$line).") Tj\n";}$commands.="ET";if($matrix&&$page===$pages[$last]){$size=count($matrix);$mod=110/max(21,$size);$x0=50;$y0=60+110;$q="\n0 0 0 rg\n";for($y=0;$y<$size;$y++){for($x=0;$x<$size;$x++){if(!empty($matrix[$y][$x]))$q.=sprintf("%.2F %.2F %.2F %.2F re\n",$x0+$x*$mod,$y0-($y+1)*$mod,$mod,$mod);}}$commands.=$q."f";}$objects[$content_id]='<< /Length '.strlen($commands)." >>\nstream\n{$commands}\nendstream";$objects[$page_id]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.$content_id.' 0 R >>';}$objects[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($kids).' >>';ksort($objects);$pdf="%PDF-1.4\n";$offsets=array(0);foreach($objects as $id=>$body){$offsets[$id]=strlen($pdf);$pdf.=$id." 0 obj\n".$body."\nendobj\n";}$xref=strlen($pdf);$pdf.="xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";for($i=1;$i<=count($objects);$i++)$pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);return $pdf.'trailer << /Size '.(count($objects)+1).' /Root 1 0 R >>'."\nstartxref\n{$xref}\n%%EOF"; }
	private function pdf_text(string $value): string {$converted=function_exists('iconv')?iconv('UTF-8','Windows-1252//TRANSLIT',$value):$value;return str_replace(array('\\','(',')',"\r","\n"),array('\\\\','\\(','\\)','',' '),(string)$converted);}
}

final class D360_Rectifying_Service {
	private D360_Rectifying_Repository $repository; private D360_Rectifying_Pdf $pdf; private ToolkitSettings $settings;
	public function __construct(D360_Rectifying_Repository $repository,D360_Rectifying_Pdf $pdf,ToolkitSettings $settings){$this->repository=$repository;$this->pdf=$pdf;$this->settings=$settings;}
	public function issue(int $order_id,int $refund_id,string $reason,int $user_id=0): array {
		if(!$this->settings->rectifying_enabled()&&!apply_filters('d360_rectifying_force_automatic',false,$order_id))throw new RuntimeException('Las facturas rectificativas están desactivadas.');$reason=trim(sanitize_textarea_field($reason));if($reason==='')throw new InvalidArgumentException('El motivo de la rectificación es obligatorio.');$existing=$this->repository->by_refund($refund_id);if($existing)return $existing;
		$order=wc_get_order($order_id);$refund=wc_get_order($refund_id);if(!$order instanceof WC_Order||!$refund instanceof WC_Order_Refund||$refund->get_parent_id()!==$order->get_id())throw new InvalidArgumentException('El reembolso no pertenece al pedido indicado.');if((float)$refund->get_amount()<=0)throw new InvalidArgumentException('El reembolso no contiene un importe confirmado.');$original=$this->original($order);$snapshot=$this->snapshot($order,$refund);$year=gmdate('Y');$suffix=$this->settings->rectifying_annual_suffix()?'F'.substr($year,-2):'';$series_key=$this->settings->rectifying_series_prefix().($this->settings->rectifying_annual_reset()?'-'.$year:'-all');$scope=((float)$refund->get_amount()+0.00001>=(float)$order->get_total())?'total':'partial';$created_via=strtolower((string)$order->get_created_via());if(method_exists($refund,'get_created_via')&&''!==(string)$refund->get_created_via())$created_via=strtolower((string)$refund->get_created_via());$origin=str_contains($created_via,'vitepos')?'vitepos':'woocommerce';$now=current_time('mysql',true);
		$data=array('refund_id'=>$refund_id,'order_id'=>$order_id,'number'=>'','sequence_no'=>0,'series_key'=>$series_key,'issued_at'=>$now,'original_number'=>$original['number'],'original_date'=>$original['date'],'original_type'=>$original['type'],'rectification_type'=>$original['type']==='simplified'?'R5':'R1','reason'=>$reason,'scope'=>$scope,'origin'=>$origin,'currency'=>$order->get_currency(),'base_total'=>$snapshot['totals']['base'],'tax_total'=>$snapshot['totals']['tax'],'surcharge_total'=>$snapshot['totals']['surcharge'],'grand_total'=>-abs((float)$refund->get_amount()),'refund_method'=>$refund->get_refunded_payment()?'Pasarela original':'Manual','snapshot'=>wp_json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'pdf_path'=>'','status'=>'issued','created_by'=>$user_id,'created_at'=>$now,'prefix'=>$this->settings->rectifying_series_prefix(),'suffix'=>$suffix);
		$document=$this->repository->issue($data,$this->settings->rectifying_initial_number());$snapshot=json_decode((string)$document['snapshot'],true)?:$snapshot;do_action('d360_rectifying_invoice_issued',$document,$refund,$order);$path=$this->pdf->create($document,$snapshot);$this->repository->set_pdf((int)$document['id'],$path);$document['pdf_path']=$path;return $document;
	}
	private function original(WC_Order $order): array {$fiscal=apply_filters('d360_rectifying_original',null,$order);if(is_array($fiscal)&&!empty($fiscal['number']))return array('number'=>(string)$fiscal['number'],'date'=>(string)$fiscal['date'],'type'=>(string)$fiscal['type']);if(!function_exists('wcpdf_get_document'))throw new RuntimeException('PDF Invoices & Packing Slips no está disponible.');$document=wcpdf_get_document('invoice',$order,false);if(!is_object($document))throw new RuntimeException('La factura original no existe; no se puede emitir un documento fiscal incompleto.');$number='';if(method_exists($document,'get_number')){$value=$document->get_number();$number=is_object($value)&&method_exists($value,'get_formatted')?(string)$value->get_formatted():(is_scalar($value)?(string)$value:'');}if($number==='')throw new RuntimeException('La factura original todavía no tiene número.');$date=method_exists($document,'get_date')?$document->get_date():null;$date_string=is_object($date)&&method_exists($date,'date')?$date->date('Y-m-d'):(method_exists($order,'get_date_created')&&$order->get_date_created()?$order->get_date_created()->date('Y-m-d'):gmdate('Y-m-d'));$preferred=class_exists('D360_Document_Service')?D360_Document_Service::get_document_type($order):'invoice';return array('number'=>$number,'date'=>$date_string,'type'=>$preferred==='ticket'?'simplified':'complete'); }
	private function snapshot(WC_Order $order,WC_Order_Refund $refund): array {$items=array();$taxes=array();$base=0.0;$tax=0.0;$surcharge=0.0;foreach(array('line_item','shipping','fee') as $type){foreach($refund->get_items($type) as $item){$line_base=(float)$item->get_total();$line_tax=(float)$item->get_total_tax();$base+=$line_base;$items[]=array('type'=>$type,'name'=>$item->get_name(),'quantity'=>(float)$item->get_quantity(),'base'=>wc_format_decimal($line_base,6),'tax'=>wc_format_decimal($line_tax,6),'total'=>wc_format_decimal($line_base+$line_tax,6));$item_taxes=(array)(($item->get_taxes()['total']??array()));$iva_rates=array();foreach($item_taxes as $rate_id=>$amount){$label=(string)WC_Tax::get_rate_label((int)$rate_id);if(false!==stripos($label,'recargo')||false!==stripos($label,'equivalencia')){$surcharge+=(float)$amount;continue;}$iva_rates[(int)$rate_id]=(float)$amount;$tax+=(float)$amount;}$iva_total=array_sum(array_map('abs',$iva_rates));foreach($iva_rates as $rate_id=>$amount){$rate=(float)WC_Tax::get_rate_percent_value($rate_id);$key=(string)$rate;if(!isset($taxes[$key]))$taxes[$key]=array('rate'=>$rate,'base'=>0.0,'tax'=>0.0);$taxes[$key]['tax']+=$amount;$taxes[$key]['base']+=$iva_total>0?$line_base*(abs($amount)/$iva_total):$line_base;}}}$pdf_settings=get_option('wpo_wcpdf_settings_general',array());$pdf_settings=is_array($pdf_settings)?$pdf_settings:array();$address=trim(implode(', ',array_filter(array((string)($pdf_settings['company_address']??get_option('woocommerce_store_address','')),(string)get_option('woocommerce_store_postcode',''),(string)get_option('woocommerce_store_city','')))));return array('order_id'=>$order->get_id(),'refund_id'=>$refund->get_id(),'issuer'=>array('name'=>sanitize_text_field((string)($pdf_settings['company_name']??get_bloginfo('name'))),'tax_id'=>sanitize_text_field((string)($pdf_settings['company_tax_id']??'')),'address'=>sanitize_text_field($address),'logo'=>esc_url_raw((string)($pdf_settings['header_logo']??''))),'customer'=>array('user_id'=>$order->get_customer_id(),'name'=>$order->get_formatted_billing_full_name(),'company'=>$order->get_billing_company(),'tax_id'=>sanitize_text_field((string)$order->get_meta('_billing_nif',true)),'email'=>$order->get_billing_email()),'coupons'=>array_map('sanitize_text_field',$order->get_coupon_codes()),'items'=>$items,'taxes'=>array_values(array_map(static fn($row)=>array('rate'=>$row['rate'],'base'=>wc_format_decimal($row['base'],6),'tax'=>wc_format_decimal($row['tax'],6)),$taxes)),'totals'=>array('base'=>wc_format_decimal($base,6),'tax'=>wc_format_decimal($tax,6),'surcharge'=>wc_format_decimal($surcharge,6),'total'=>wc_format_decimal(-abs((float)$refund->get_amount()),6)),'captured_at'=>current_time('mysql',true)); }
}

final class D360_Rectifying_Invoice_Module {
	private ToolkitSettings $settings; private D360_Rectifying_Repository $repository; private D360_Rectifying_Service $service;
	public function __construct(ToolkitSettings $settings,D360_Rectifying_Repository $repository,D360_Rectifying_Service $service){$this->settings=$settings;$this->repository=$repository;$this->service=$service;add_action('init',array($repository,'maybe_install'),5);add_action('admin_init',array($this,'protect_existing'));add_action('woocommerce_order_refunded',array($this,'refund_created'),20,2);add_action('add_meta_boxes',array($this,'metabox'));add_action('admin_menu',array($this,'menu'),25);add_action('admin_post_d360_issue_rectifying',array($this,'issue_action'));add_action('admin_post_d360_preview_rectifying',array($this,'preview_action'));add_action('admin_post_d360_download_rectifying',array($this,'download_action'));add_action('admin_post_d360_export_rectifying',array($this,'export_action'));add_action('woocommerce_account_dashboard',array($this,'render_customer_history'));}
	public function refund_created(int $order_id,int $refund_id): void {$forced=(bool)apply_filters('d360_rectifying_force_automatic',false,$order_id);if(!$forced&&!$this->settings->rectifying_automatic_issue())return;$refund=wc_get_order($refund_id);$reason=$refund instanceof WC_Order_Refund?trim((string)$refund->get_reason()):'';if($reason===''&&$forced)$reason='Devolución de mercancía';if($reason==='')return;try{$this->service->issue($order_id,$refund_id,$reason,0);}catch(Throwable $e){do_action('d360_rectifying_invoice_error',$e,$order_id,$refund_id);}}
	public function metabox(): void {$screens=array('shop_order');if(function_exists('wc_get_page_screen_id'))$screens[]=wc_get_page_screen_id('shop-order');foreach(array_unique($screens) as $screen)add_meta_box('d360-rectifying',__('Corrective invoices','d360-pos-documents'),array($this,'render_metabox'),$screen,'normal','default');}
	public function render_metabox($post_or_order): void {$order=$post_or_order instanceof WC_Order?$post_or_order:wc_get_order($post_or_order->ID??0);if(!$order)return;echo '<p><strong>'.esc_html__('Original invoice:','d360-pos-documents').'</strong> '.esc_html($this->original_label($order)).'</p>';$refunds=$order->get_refunds();if(!$refunds){echo '<p>'.esc_html__('There are no native WooCommerce refunds. If VitePOS only printed a return ticket, the refund linked to the order must be created or found first.','d360-pos-documents').'</p>';return;}foreach($refunds as $refund){$doc=$this->repository->by_refund($refund->get_id());$refund_amount=wc_format_decimal($refund->get_amount(),wc_get_price_decimals()).' '.$order->get_currency();echo '<section style="border-top:1px solid #ddd;padding:10px 0"><strong>'.esc_html(sprintf(/* translators: 1: refund ID, 2: refunded amount and currency. */__('Refund #%1$d: %2$s','d360-pos-documents'),$refund->get_id(),$refund_amount)).'</strong>';if($doc){echo '<p>'.esc_html(sprintf(/* translators: %s: credit note number. */__('Issued: %s','d360-pos-documents'),$doc['number'])).' <a class="button" href="'.esc_url($this->action_url('d360_download_rectifying',(int)$doc['id'])).'">'.esc_html__('Download PDF','d360-pos-documents').'</a></p>';}else{echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="order_id" value="'.esc_attr((string)$order->get_id()).'"><input type="hidden" name="refund_id" value="'.esc_attr((string)$refund->get_id()).'">';wp_nonce_field('d360_issue_rectifying');echo '<p><label>'.esc_html__('Reason for the correction','d360-pos-documents').'<br><textarea required name="reason" rows="2" style="width:100%">'.esc_textarea((string)$refund->get_reason()).'</textarea></label></p><button class="button" type="submit" name="action" value="d360_preview_rectifying">'.esc_html__('Preview','d360-pos-documents').'</button> <button class="button button-primary" type="submit" name="action" value="d360_issue_rectifying">'.esc_html__('Issue credit note','d360-pos-documents').'</button></form>';}echo '</section>';}}
	public function protect_existing(): void {$uploads=wp_upload_dir();if(!empty($uploads['error']))return;$base=trailingslashit($uploads['basedir']).'digitalizat360';if(!is_dir($base))return;D360_Rectifying_Pdf::protect($base);foreach(array_merge(array($base.'/rectifying'),(array)glob($base.'/rectifying/*',GLOB_ONLYDIR)) as $dir){if(is_string($dir))D360_Rectifying_Pdf::protect($dir);}}
	public function menu(): void {add_submenu_page('woocommerce',__('Corrective invoices','d360-pos-documents'),__('Credit notes','d360-pos-documents'),'manage_woocommerce','d360-rectifying',array($this,'render_list'));}
	public function render_list(): void {if(!current_user_can('manage_woocommerce'))wp_die(esc_html__('Not allowed.','d360-pos-documents'));$filters=$this->filters();$rows=$this->repository->list($filters);$export=wp_nonce_url(add_query_arg(array_merge(array('action'=>'d360_export_rectifying'),$filters),admin_url('admin-post.php')),'d360_export_rectifying');echo '<div class="wrap"><h1>'.esc_html__('Corrective invoices','d360-pos-documents').'</h1><form method="get"><input type="hidden" name="page" value="d360-rectifying"><input type="month" name="month" value="'.esc_attr($filters['month']).'"><input name="customer" placeholder="'.esc_attr__('Customer','d360-pos-documents').'" value="'.esc_attr($filters['customer']).'"><input name="number" placeholder="'.esc_attr__('Credit note number','d360-pos-documents').'" value="'.esc_attr($filters['number']).'"><input name="original" placeholder="'.esc_attr__('Original invoice','d360-pos-documents').'" value="'.esc_attr($filters['original']).'"><select name="scope"><option value="">'.esc_html__('Full and partial','d360-pos-documents').'</option><option value="total" '.selected($filters['scope'],'total',false).'>'.esc_html__('Total','d360-pos-documents').'</option><option value="partial" '.selected($filters['scope'],'partial',false).'>'.esc_html__('Partial','d360-pos-documents').'</option></select> <button class="button">'.esc_html__('Filter','d360-pos-documents').'</button></form><p><a class="button" href="'.esc_url($export).'">'.esc_html__('Export CSV','d360-pos-documents').'</a></p><table class="widefat striped"><thead><tr><th>'.esc_html__('Number','d360-pos-documents').'</th><th>'.esc_html__('Date','d360-pos-documents').'</th><th>'.esc_html__('Order','d360-pos-documents').'</th><th>'.esc_html__('Original','d360-pos-documents').'</th><th>'.esc_html__('Reason','d360-pos-documents').'</th><th>'.esc_html__('Base','d360-pos-documents').'</th><th>'.esc_html__('VAT','d360-pos-documents').'</th><th>'.esc_html__('Total','d360-pos-documents').'</th><th></th></tr></thead><tbody>';foreach($rows as $row)echo '<tr><td>'.esc_html($row['number']).'</td><td>'.esc_html($row['issued_at']).'</td><td>#'.esc_html($row['order_id']).'</td><td>'.esc_html($row['original_number']).'</td><td>'.esc_html($row['reason']).'</td><td>'.esc_html($row['base_total']).'</td><td>'.esc_html($row['tax_total']).'</td><td>'.esc_html($row['grand_total'].' '.$row['currency']).'</td><td><a href="'.esc_url($this->action_url('d360_download_rectifying',(int)$row['id'])).'">PDF</a></td></tr>';echo '</tbody></table></div>';}
	public function issue_action(): void {$this->guard();check_admin_referer('d360_issue_rectifying');$refund_id=$this->request_id($_POST,'refund_id');$order_id=$this->request_id($_POST,'order_id');$reason=isset($_POST['reason'])&&is_scalar($_POST['reason'])?sanitize_textarea_field(wp_unslash((string)$_POST['reason'])):'';try{$doc=$this->service->issue($order_id,$refund_id,$reason,get_current_user_id());$order=wc_get_order($order_id);$edit_url=$order&&method_exists($order,'get_edit_order_url')?$order->get_edit_order_url():admin_url('edit.php?post_type=shop_order');wp_safe_redirect(add_query_arg('d360_rectifying',(int)$doc['id'],$edit_url));}catch(Throwable $e){wp_die(esc_html($e->getMessage()));}exit;}
	public function preview_action(): void {$this->guard();check_admin_referer('d360_issue_rectifying');$refund_id=$this->request_id($_POST,'refund_id');$order_id=$this->request_id($_POST,'order_id');$reason=isset($_POST['reason'])&&is_scalar($_POST['reason'])?sanitize_textarea_field(wp_unslash((string)$_POST['reason'])):'';$order=wc_get_order($order_id);$refund=wc_get_order($refund_id);if(!$order||!$refund||$refund->get_parent_id()!==$order_id||$reason==='')wp_die(esc_html__('The preview cannot be prepared.','d360-pos-documents'));echo '<div class="wrap"><h1>'.esc_html__('Credit note preview','d360-pos-documents').'</h1><p>'.esc_html(sprintf(/* translators: 1: order ID, 2: refund ID, 3: refunded amount. */__('Order #%1$d, refund #%2$d, amount -%3$s.','d360-pos-documents'),$order_id,$refund_id,$refund->get_amount())).'</p><p><strong>'.esc_html__('Reason:','d360-pos-documents').'</strong> '.esc_html($reason).'</p><p>'.esc_html__('The preview does not assign a number. Go back to the order to issue it.','d360-pos-documents').'</p></div>';exit;}
	public function download_action(): void {
		$this->guard();
		check_admin_referer('d360_download_rectifying');
		$id=$this->request_id($_GET,'document_id');
		$doc=$this->repository->by_id($id);
		if(!$doc)wp_die(esc_html__('Document not found.','d360-pos-documents'));
		$path=(string)$doc['pdf_path'];
		if(!is_file($path)){$snapshot=json_decode((string)$doc['snapshot'],true)?:array();$path=(new D360_Rectifying_Pdf())->create($doc,$snapshot);$this->repository->set_pdf($id,$path);}
		global $wp_filesystem;
		if(!function_exists('WP_Filesystem'))require_once ABSPATH.'wp-admin/includes/file.php';
		WP_Filesystem();
		$pdf=$wp_filesystem?(string)$wp_filesystem->get_contents($path):'';
		if(''===$pdf)wp_die(esc_html__('The credit note PDF could not be read.','d360-pos-documents'));
		nocache_headers();
		header('Content-Type: application/pdf');
		header('Content-Disposition: attachment; filename="'.sanitize_file_name($doc['number']).'.pdf"');
		header('Content-Length: '.(string)strlen($pdf));
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF file sent as a download.
		exit;
	}
	public function export_action(): void {
		$this->guard();
		check_admin_referer('d360_export_rectifying');
		$rows=$this->repository->list($this->filters());
		nocache_headers();
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="d360-facturas-rectificativas.csv"');
		$fh=fopen('php://output','w'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams the CSV export to the browser.
		fputcsv($fh,array('numero','fecha','cliente','pedido','reembolso','factura_original','motivo','base','iva','recargo','total','estado','alcance'));foreach($rows as $row){$snapshot=json_decode((string)$row['snapshot'],true)?:array();fputcsv($fh,array($row['number'],$row['issued_at'],$snapshot['customer']['name']??'',$row['order_id'],$row['refund_id'],$row['original_number'],$row['reason'],$row['base_total'],$row['tax_total'],$row['surcharge_total'],$row['grand_total'],$row['status'],$row['scope']));}
		fclose($fh); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output stream.
		exit;
	}
	public function render_customer_history(): void {$user_id=get_current_user_id();if($user_id<=0)return;$rows=array_filter($this->repository->list(),static function($row)use($user_id){$snapshot=json_decode((string)$row['snapshot'],true)?:array();return (int)($snapshot['customer']['user_id']??0)===$user_id;});if(!$rows)return;echo '<h2>'.esc_html__('Corrective invoices','d360-pos-documents').'</h2><table class="woocommerce-orders-table shop_table shop_table_responsive"><thead><tr><th>'.esc_html__('Number','d360-pos-documents').'</th><th>'.esc_html__('Date','d360-pos-documents').'</th><th>'.esc_html__('Order','d360-pos-documents').'</th><th>'.esc_html__('Total','d360-pos-documents').'</th></tr></thead><tbody>';foreach($rows as $row)echo '<tr><td>'.esc_html($row['number']).'</td><td>'.esc_html($row['issued_at']).'</td><td>#'.esc_html($row['order_id']).'</td><td>'.esc_html($row['grand_total'].' '.$row['currency']).'</td></tr>';echo '</tbody></table>';}
	private function guard(): void {if(!current_user_can('manage_woocommerce'))wp_die(esc_html__('Not allowed.','d360-pos-documents'));}
	private function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters of an admin list; the export action verifies its own nonce.
		$filters=array('month'=>$this->request_text($_GET,'month'),'customer'=>$this->request_text($_GET,'customer'),'number'=>$this->request_text($_GET,'number'),'original'=>$this->request_text($_GET,'original'),'scope'=>sanitize_key($this->request_text($_GET,'scope')));
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return $filters;
	}
	private function action_url(string $action,int $id): string {return wp_nonce_url(admin_url('admin-post.php?action='.$action.'&document_id='.$id),$action);}
	private function original_label(WC_Order $order): string {if(!function_exists('wcpdf_get_document'))return __('PDF Invoices not available','d360-pos-documents');$doc=wcpdf_get_document('invoice',$order,false);if(!is_object($doc))return __('Not issued','d360-pos-documents');if(!method_exists($doc,'get_number'))return __('No number','d360-pos-documents');$number=$doc->get_number();return is_object($number)&&method_exists($number,'get_formatted')?(string)$number->get_formatted():(string)$number;}
	private function request_id(array $source,string $key): int {return isset($source[$key])&&is_scalar($source[$key])?absint(wp_unslash((string)$source[$key])):0;}
	private function request_text(array $source,string $key): string {return isset($source[$key])&&is_scalar($source[$key])?sanitize_text_field(wp_unslash((string)$source[$key])):'';}
}

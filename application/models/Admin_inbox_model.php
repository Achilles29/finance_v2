<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Admin_inbox_model extends CI_Model
{
    private const TABLE = 'app_admin_inbox';

    public function ready(): bool
    {
        if (!$this->db->table_exists(self::TABLE)) return false;
        foreach (['recipient_user_id','notification_key','event_code','source_id','title','message','target_url','priority','payload_hash','status','read_at','resolved_at','created_at','updated_at'] as $field) {
            if (!$this->db->field_exists($field,self::TABLE)) return false;
        }
        return true;
    }

    private function clean(string $value, int $limit): string
    {
        $value = trim(preg_replace('/[\x00-\x1F\x7F]+/u',' ',strip_tags($value)));
        return mb_substr($value,0,$limit,'UTF-8');
    }

    private function event(string $code, string $key, ?int $sourceId, string $title, string $message, string $url, string $priority, string $createdAt = ''): array
    {
        $title = $this->clean($title,180);
        $message = $this->clean($message,500);
        $url = trim($url);
        if ($url === '' || preg_match('~\A(?:https?:)?//|\Ajavascript:~i',$url)) $url = 'admin-inbox';
        $url = site_url(ltrim($url,'/'));
        return [
            'notification_key'=>$key,'event_code'=>$code,'source_id'=>$sourceId,'title'=>$title,
            'message'=>$message,'target_url'=>mb_substr($url,0,255),'priority'=>$priority,
            'payload_hash'=>hash('sha256',json_encode([$title,$message,$url],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)),
            'created_at'=>$createdAt !== '' ? $createdAt : date('Y-m-d H:i:s'),
        ];
    }

    private function collect(): array
    {
        $events = [];
        if ($this->db->table_exists('att_pending_request') && $this->db->table_exists('org_employee')) {
            $monthStart=date('Y-m-01'); $monthEnd=date('Y-m-t');
            $rows = $this->db->query("SELECT r.id,r.request_date,r.request_type,r.created_at,e.employee_name
                FROM att_pending_request r JOIN org_employee e ON e.id=r.employee_id
                WHERE r.status='PENDING' AND r.request_date BETWEEN ? AND ? ORDER BY r.created_at DESC,r.id DESC",[$monthStart,$monthEnd])->result_array();
            foreach ($rows as $row) {
                $id=(int)$row['id'];
                $events[]=$this->event('ATTENDANCE_PENDING','ATTENDANCE:'.$id,$id,'Pengajuan absensi menunggu',
                    (string)$row['employee_name'].' · '.str_replace('_',' ',(string)$row['request_type']).' · '.(string)$row['request_date'],
                    'attendance/pending-requests?request_id='.$id,'HIGH',(string)$row['created_at']);
            }
        }
        if ($this->db->table_exists('pur_division_request') && $this->db->table_exists('mst_operational_division')) {
            $rows = $this->db->query("SELECT r.id,r.request_no,r.request_date,r.destination_type,r.created_at,d.name division_name
                FROM pur_division_request r JOIN mst_operational_division d ON d.id=r.division_id
                WHERE r.status='SUBMITTED' ORDER BY r.created_at DESC,r.id DESC")->result_array();
            foreach ($rows as $row) {
                $id=(int)$row['id'];
                $events[]=$this->event('DIVISION_REQUEST_PENDING','DIVISION_REQUEST:'.$id,$id,'Pengajuan divisi menunggu verifikasi',
                    (string)$row['request_no'].' · '.(string)$row['division_name'].' / '.(string)$row['destination_type'].' · '.(string)$row['request_date'],
                    'procurement/division-po-sr/detail/'.$id,'HIGH',(string)$row['created_at']);
            }
        }
        if ($this->db->table_exists('inv_stock_adjustment')) {
            $timeColumn = $this->db->field_exists('posted_at','inv_stock_adjustment') ? 'posted_at' : 'created_at';
            $rows = $this->db->query("SELECT id,adjustment_no,adjustment_date,stock_scope,destination_type,{$timeColumn} event_at
                FROM inv_stock_adjustment WHERE status='POSTED' AND {$timeColumn}>=NOW()-INTERVAL 24 HOUR
                ORDER BY {$timeColumn} DESC,id DESC")->result_array();
            foreach ($rows as $row) {
                $id=(int)$row['id'];
                $events[]=$this->event('STOCK_ADJUSTMENT_POSTED','STOCK_ADJUSTMENT:'.$id,$id,'Adjustment stok diposting',
                    (string)$row['adjustment_no'].' · '.(string)$row['stock_scope'].' / '.(string)$row['destination_type'].' · '.(string)$row['adjustment_date'],
                    'inventory/stock/adjustment/'.(strtoupper((string)$row['stock_scope'])==='DIVISION'?'division':'warehouse').'?tab=rincian&month='.rawurlencode(substr((string)$row['adjustment_date'],0,7)).'&q='.rawurlencode((string)$row['adjustment_no']),'NORMAL',(string)$row['event_at']);
            }
        }
        if ($this->db->table_exists('inv_stock_deficit')) {
            $rows = $this->db->query("SELECT MAX(d.id) id,d.stock_domain,d.location_scope,d.division_id,d.destination_type,
                    d.item_id,d.material_id,d.component_id,d.buy_uom_id,d.content_uom_id,d.profile_key,
                    COUNT(*) item_count,COALESCE(SUM(d.qty_remaining),0) remaining_qty,
                    COALESCE(SUM(d.qty_remaining*d.estimated_unit_cost),0) estimated_value,
                    MAX(od.name) division_name,MAX(COALESCE(mi.item_name,mm.material_name,mc.component_name,'-')) inventory_name
                FROM inv_stock_deficit d
                LEFT JOIN mst_operational_division od ON od.id=d.division_id
                LEFT JOIN mst_item mi ON mi.id=d.item_id
                LEFT JOIN mst_material mm ON mm.id=d.material_id
                LEFT JOIN mst_component mc ON mc.id=d.component_id
                WHERE d.status='OPEN' AND d.qty_remaining>0
                GROUP BY d.stock_domain,d.location_scope,d.division_id,d.destination_type,d.item_id,d.material_id,
                    d.component_id,d.buy_uom_id,d.content_uom_id,d.profile_key")->result_array();
            foreach ($rows as $row) {
                $domain=strtoupper((string)$row['stock_domain']);
                $count=(int)$row['item_count'];
                $qty=number_format((float)$row['remaining_qty'],2,',','.');
                $value='Rp '.number_format((float)$row['estimated_value'],2,',','.');
                $identity=[$domain,$row['location_scope'],$row['division_id'],$row['destination_type'],$row['item_id'],$row['material_id'],$row['component_id'],$row['buy_uom_id'],$row['content_uom_id'],$row['profile_key']];
                $where=trim(implode(' / ',array_filter([(string)$row['division_name'],(string)$row['destination_type']])), ' /');
                $context=($where!==''?' · '.$where:'');
                $events[]=$this->event('STOCK_DEFICIT_ACTIVE','STOCK_DEFICIT:'.hash('sha256',json_encode($identity)) ,(int)$row['id'],'Defisit stok aktif · '.(string)$row['inventory_name'],
                    $count.' profil terbuka'.$context.' · sisa '.$qty.' · nilai '.$value,
                    'inventory/stock/deficits/detail/'.(int)$row['id'],'HIGH');
            }
        }
        return $events;
    }

    public function sync(int $userId): void
    {
        if ($userId<=0 || !$this->ready()) throw new RuntimeException('Kotak masuk belum siap. Migrasi inbox perlu diterapkan.');
        $events=$this->collect();
        $byCode=[];
        foreach ($events as $event) $byCode[$event['event_code']][]=$event;
        $codes=['ATTENDANCE_PENDING','DIVISION_REQUEST_PENDING','STOCK_ADJUSTMENT_POSTED','STOCK_DEFICIT_ACTIVE'];
        $this->db->trans_begin();
        try {
            foreach ($codes as $code) {
                $active=$byCode[$code] ?? [];
                $activeKeys=array_fill_keys(array_column($active,'notification_key'),true);
                $open=$this->db->select('notification_key')->from(self::TABLE)->where('recipient_user_id',$userId)->where('event_code',$code)->where('status','OPEN')->get()->result_array();
                foreach ($open as $item) {
                    if (!isset($activeKeys[(string)$item['notification_key']])) {
                        $this->db->where('recipient_user_id',$userId)->where('notification_key',(string)$item['notification_key'])->where('status','OPEN')->update(self::TABLE,['status'=>'RESOLVED','resolved_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
                    }
                }
            }
            foreach ($events as $event) {
                $this->db->query("INSERT INTO ".self::TABLE." (recipient_user_id,notification_key,event_code,source_id,title,message,target_url,priority,payload_hash,status,created_at,updated_at)
                    VALUES (?,?,?,?,?,?,?,?,?,'OPEN',?,NOW())
                    ON DUPLICATE KEY UPDATE
                    read_at=IF(status='RESOLVED' OR payload_hash<>VALUES(payload_hash),NULL,read_at),
                    resolved_at=NULL,title=VALUES(title),message=VALUES(message),target_url=VALUES(target_url),priority=VALUES(priority),
                    payload_hash=VALUES(payload_hash),status='OPEN',updated_at=NOW()",[
                    $userId,$event['notification_key'],$event['event_code'],$event['source_id'],$event['title'],$event['message'],$event['target_url'],
                    $event['priority'],$event['payload_hash'],$event['created_at']]);
            }
            if ($this->db->trans_status()===false || $this->db->trans_commit()===false) throw new RuntimeException('Gagal memperbarui kotak masuk.');
        } catch (Throwable $error) {
            $this->db->trans_rollback();
            throw $error;
        }
    }

    public function unreadCount(int $userId): int
    {
        return (int)$this->db->where('recipient_user_id',$userId)->where('status','OPEN')->where('read_at IS NULL',null,false)->count_all_results(self::TABLE);
    }

    public function latest(int $userId, int $limit=8): array
    {
        return $this->db->from(self::TABLE)->where('recipient_user_id',$userId)->where('status','OPEN')
            ->order_by('read_at IS NULL','DESC',false)->order_by('updated_at','DESC')->limit(max(1,min(100,$limit)))->get()->result_array();
    }

    private function applyListFilter(int $userId, string $filter): void
    {
        $this->db->from(self::TABLE)->where('recipient_user_id',$userId);
        if ($filter==='UNREAD') $this->db->where('status','OPEN')->where('read_at IS NULL',null,false);
        else $this->db->where('read_at IS NOT NULL',null,false);
    }

    public function countList(int $userId, string $filter='UNREAD'): int
    {
        $this->applyListFilter($userId,$filter);
        return (int)$this->db->count_all_results();
    }

    public function list(int $userId, string $filter='UNREAD', int $limit=50, int $offset=0): array
    {
        $this->applyListFilter($userId,$filter);
        return $this->db->order_by('updated_at','DESC')->order_by('id','DESC')
            ->limit(max(1,min(50,$limit)),max(0,$offset))->get()->result_array();
    }

    private function detailField(string $label, $value): array
    {
        $value=is_scalar($value)?trim((string)$value):'';
        return ['label'=>$label,'value'=>$this->clean($value!==''?$value:'-',240)];
    }

    private function quantity($value, string $unit=''): string
    {
        return number_format((float)$value,2,',','.').($unit!==''?' '.$unit:'');
    }

    public function detail(int $userId, int $inboxId): ?array
    {
        $inbox=$this->db->select('event_code,source_id')->from(self::TABLE)
            ->where('id',$inboxId)->where('recipient_user_id',$userId)->limit(1)->get()->row_array();
        if (!$inbox) return null;
        $code=(string)$inbox['event_code'];
        $id=(int)$inbox['source_id'];
        $items=[];
        if ($code==='ATTENDANCE_PENDING' && $this->db->table_exists('att_pending_request')) {
            $row=$this->db->query("SELECT r.*,e.employee_name,d.division_name FROM att_pending_request r JOIN org_employee e ON e.id=r.employee_id LEFT JOIN org_division d ON d.id=e.division_id WHERE r.id=?",[$id])->row_array();
            if (!$row) return ['items'=>[]];
            $items[]=['title'=>'Permintaan absensi','fields'=>[
                $this->detailField('Pegawai',$row['employee_name']),$this->detailField('Divisi',$row['division_name']??''),
                $this->detailField('Tanggal',date('d-m-Y',strtotime((string)$row['request_date']))),
                $this->detailField('Jenis',str_replace('_',' ',(string)$row['request_type'])),
                $this->detailField('Jam masuk diminta',$row['requested_checkin_at']??''),
                $this->detailField('Jam pulang diminta',$row['requested_checkout_at']??''),
                $this->detailField('Status diminta',$row['requested_status']??''),
                $this->detailField('Alasan',$row['reason']??''),
            ]];
        } elseif ($code==='DIVISION_REQUEST_PENDING' && $this->db->table_exists('pur_division_request_line')) {
            $header=$this->db->query("SELECT r.request_no,r.request_date,r.needed_date,r.destination_type,r.notes,d.name division_name FROM pur_division_request r LEFT JOIN mst_operational_division d ON d.id=r.division_id WHERE r.id=?",[$id])->row_array();
            if (!$header) return ['items'=>[]];
            $items[]=['title'=>'Pengajuan '.(string)$header['request_no'],'fields'=>[
                $this->detailField('Divisi',$header['division_name']??''),$this->detailField('Tujuan',$header['destination_type']),
                $this->detailField('Tanggal pengajuan',date('d-m-Y',strtotime((string)$header['request_date']))),
                $this->detailField('Dibutuhkan',$header['needed_date']??''),$this->detailField('Catatan',$header['notes']??''),
            ]];
            $lines=$this->db->query("SELECT l.*,COALESCE(i.item_name,m.material_name,l.profile_name,'Barang') item_name,v.vendor_name FROM pur_division_request_line l LEFT JOIN mst_item i ON i.id=l.item_id LEFT JOIN mst_material m ON m.id=l.material_id LEFT JOIN mst_vendor v ON v.id=l.vendor_id WHERE l.request_id=? ORDER BY l.line_no LIMIT 100",[$id])->result_array();
            foreach($lines as $line){
                $profile=trim((string)($line['profile_brand']??''));
                $items[]=['title'=>(string)$line['item_name'].($profile!==''?' / '.$profile:''),'fields'=>[
                    $this->detailField('Jumlah diminta',$this->quantity($line['qty_buy_requested'],$line['profile_buy_uom_code']??'')),
                    $this->detailField('Setara isi',$this->quantity($line['qty_content_requested'],$line['profile_content_uom_code']??'')),
                    $this->detailField('Rute',str_replace('_',' ',(string)$line['routed_to'])),
                    $this->detailField('Dialokasikan SR / PO',$this->quantity($line['qty_content_to_sr'],$line['profile_content_uom_code']??'').' / '.$this->quantity($line['qty_content_to_po'],$line['profile_content_uom_code']??'')),
                    $this->detailField('Vendor',$line['vendor_name']??''),$this->detailField('Catatan',$line['notes']??''),
                ]];
            }
        } elseif ($code==='STOCK_ADJUSTMENT_POSTED' && $this->db->table_exists('inv_stock_adjustment_line')) {
            $header=$this->db->query("SELECT a.*,d.name division_name,cu.username created_name,pu.username posted_name FROM inv_stock_adjustment a LEFT JOIN mst_operational_division d ON d.id=a.division_id LEFT JOIN auth_user cu ON cu.id=a.created_by LEFT JOIN auth_user pu ON pu.id=a.posted_by WHERE a.id=?",[$id])->row_array();
            if (!$header) return ['items'=>[]];
            $items[]=['title'=>'Dokumen '.(string)$header['adjustment_no'],'fields'=>[
                $this->detailField('Tanggal',date('d-m-Y',strtotime((string)$header['adjustment_date']))),
                $this->detailField('Lokasi',trim((string)$header['stock_scope'].' / '.(string)($header['division_name']??'').' / '.(string)$header['destination_type'],' /')),
                $this->detailField('Catatan / alasan umum',$header['notes']??''),
                $this->detailField('Dibuat oleh',$header['created_name']??''),$this->detailField('Diposting oleh',$header['posted_name']??''),
                $this->detailField('Waktu posting',$header['posted_at']??''),
            ]];
            $lines=$this->db->query("SELECT l.*,COALESCE(i.item_name,m.material_name,l.profile_name,'Barang') item_name FROM inv_stock_adjustment_line l LEFT JOIN mst_item i ON i.id=l.item_id LEFT JOIN mst_material m ON m.id=l.material_id WHERE l.adjustment_id=? ORDER BY l.line_no LIMIT 100",[$id])->result_array();
            foreach($lines as $line){
                $unit=(string)($line['profile_content_uom_code']??''); $fields=[];
                $fields[]=$this->detailField('Mode input',str_replace('_',' ',(string)$line['input_mode']));
                $fields[]=$this->detailField('Saldo tersedia saat input',$this->quantity($line['available_qty_content'],$unit));
                if($line['system_qty_snapshot_content']!==null) $fields[]=$this->detailField('Stok sistem ke fisik',$this->quantity($line['system_qty_snapshot_content'],$unit).' -> '.$this->quantity($line['physical_qty_snapshot_content'],$unit));
                foreach([
                    ['qty_adjustment_plus_content','adjustment_plus_reason_code','Penambahan'],['qty_variance_content','variance_reason_code','Selisih / koreksi'],
                    ['qty_waste_content','waste_reason_code','Waste'],['qty_spoil_content','spoil_reason_code','Spoilage'],['qty_process_loss_content','process_loss_reason_code','Process loss'],
                ] as [$qtyCol,$reasonCol,$label]){
                    $qty=(float)($line[$qtyCol]??0); if(abs($qty)<0.0001) continue;
                    $reason=trim((string)($line[$reasonCol]??''));
                    $fields[]=$this->detailField($label,$this->quantity($qty,$unit).($reason!==''?' · Alasan: '.str_replace('_',' ',$reason):''));
                }
                if((float)$line['deficit_settled_qty_content']>0) $fields[]=$this->detailField('Defisit tertutup',$this->quantity($line['deficit_settled_qty_content'],$unit));
                $fields[]=$this->detailField('Nilai satuan','Rp '.number_format((float)$line['unit_cost'],0,',','.'));
                if(trim((string)$line['note'])!=='') $fields[]=$this->detailField('Catatan baris',$line['note']);
                $profile=trim(implode(' / ',array_filter([(string)($line['profile_brand']??''),(string)($line['profile_description']??'')])));
                $items[]=['title'=>(string)$line['item_name'].($profile!==''?' · '.$profile:''),'fields'=>$fields?:[$this->detailField('Perubahan','Tidak ada quantity yang tercatat')]];
            }
        } elseif ($code==='STOCK_DEFICIT_ACTIVE' && $this->db->table_exists('inv_stock_deficit')) {
            $base=$this->db->query("SELECT d.*,COALESCE(i.item_name,m.material_name,c.component_name,'Barang') item_name,od.name division_name FROM inv_stock_deficit d LEFT JOIN mst_item i ON i.id=d.item_id LEFT JOIN mst_material m ON m.id=d.material_id LEFT JOIN mst_component c ON c.id=d.component_id LEFT JOIN mst_operational_division od ON od.id=d.division_id WHERE d.id=?",[$id])->row_array();
            if (!$base) return ['items'=>[]];
            $related=$this->db->query("SELECT COALESCE(SUM(qty_remaining),0) qty_remaining,COALESCE(SUM(estimated_total_value),0) estimated_total_value FROM inv_stock_deficit WHERE status='OPEN' AND qty_remaining>0 AND stock_domain=? AND location_scope=? AND division_id <=> ? AND destination_type <=> ? AND item_id <=> ? AND material_id <=> ? AND component_id <=> ? AND buy_uom_id <=> ? AND content_uom_id <=> ? AND profile_key <=> ?",[
                $base['stock_domain'],$base['location_scope'],$base['division_id'],$base['destination_type'],$base['item_id'],$base['material_id'],$base['component_id'],$base['buy_uom_id'],$base['content_uom_id'],$base['profile_key'],
            ])->row_array()??[];
            $where=trim(implode(' / ',array_filter([(string)($base['division_name']??''),(string)($base['destination_type']??'')])), ' /');
            $items[]=['title'=>(string)$base['item_name'],'fields'=>[
                $this->detailField('Lokasi',$where!==''?$where:(string)$base['location_scope']),
                $this->detailField('Sisa defisit',$this->quantity($related['qty_remaining']??0)),
                $this->detailField('Nilai estimasi','Rp '.number_format((float)($related['estimated_total_value']??0),2,',','.')),
            ]];
        }
        return ['items'=>$items];
    }

    public function markRead(int $userId, int $id): bool
    {
        return $this->db->where('recipient_user_id',$userId)->where('id',$id)->where('status','OPEN')->update(self::TABLE,['read_at'=>date('Y-m-d H:i:s')]);
    }

    public function markAllRead(int $userId): bool
    {
        return $this->db->where('recipient_user_id',$userId)->where('status','OPEN')->where('read_at IS NULL',null,false)->update(self::TABLE,['read_at'=>date('Y-m-d H:i:s')]);
    }

    public function markManyRead(int $userId, array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));
        if ($userId <= 0 || !$ids) return 0;
        $ids = array_slice($ids, 0, 300);
        $this->db->where('recipient_user_id',$userId)->where_in('id',$ids)->where('status','OPEN')->where('read_at IS NULL',null,false)
            ->update(self::TABLE,['read_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
        return max(0, (int)$this->db->affected_rows());
    }
}

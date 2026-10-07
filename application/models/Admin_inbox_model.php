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
            $rows = $this->db->query("SELECT r.id,r.request_date,r.request_type,r.created_at,e.employee_name
                FROM att_pending_request r JOIN org_employee e ON e.id=r.employee_id
                WHERE r.status='PENDING' ORDER BY r.created_at DESC,r.id DESC")->result_array();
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
                $value='Rp '.number_format((float)$row['estimated_value'],0,',','.');
                $identity=[$domain,$row['location_scope'],$row['division_id'],$row['destination_type'],$row['item_id'],$row['material_id'],$row['component_id'],$row['buy_uom_id'],$row['content_uom_id'],$row['profile_key']];
                $where=trim(implode(' / ',array_filter([(string)$row['division_name'],(string)$row['destination_type']])), ' /');
                $context=($where!==''?' · '.$where:'');
                $events[]=$this->event('STOCK_DEFICIT_ACTIVE','STOCK_DEFICIT:'.hash('sha256',json_encode($identity)) ,(int)$row['id'],'Defisit stok aktif · '.(string)$row['inventory_name'],
                    $count.' kejadian terbuka'.$context.' · sisa '.$qty.' · estimasi '.$value,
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

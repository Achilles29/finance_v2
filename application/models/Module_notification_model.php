<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Module_notification.php';

class Module_notification_model extends CI_Model
{
    private bool $schemaReady = false;

    private function notification_url(string $path): string
    {
        $url=site_url($path);
        if(PHP_SAPI!=='cli' && !defined('STDIN')) return $url;
        $parts=parse_url($url);
        if(!is_array($parts) || !in_array(strtolower((string)($parts['host']??'')),['localhost','127.0.0.1','::1'],true)) return $url;
        $canonical=trim((string)getenv('FINANCE_BASE_URL'));
        $canonicalParts=$canonical!==''?parse_url($canonical):false;
        if(!is_array($canonicalParts) || empty($canonicalParts['host']) || strtolower((string)($canonicalParts['scheme']??''))!=='https'
            || isset($canonicalParts['user']) || isset($canonicalParts['pass']) || isset($canonicalParts['query']) || isset($canonicalParts['fragment'])) {
            $canonical='https://core.namuacoffee.com/';
            $canonicalParts=parse_url($canonical);
        }
        $suffix=(string)($parts['path']??'/');
        if(isset($parts['query'])) $suffix.='?'.$parts['query'];
        return rtrim($canonical,'/').'/'.ltrim($suffix,'/');
    }

    private function canonicalize_message_urls(string $message): string
    {
        $root=parse_url($this->notification_url(''));
        if(!is_array($root) || empty($root['scheme']) || empty($root['host'])) return $message;
        $origin=strtolower((string)$root['scheme']).'://'.(string)$root['host'].(isset($root['port'])?':'.(int)$root['port']:'');
        return (string)preg_replace('~https?://(?:localhost|127\.0\.0\.1|\[::1\])(?::\d+)?(?=/|\b)~i',$origin,$message);
    }

    public function ready(): bool
    {
        if ($this->schemaReady) return true;
        $required = [
            'app_notification_rule' => ['channel','event_code','is_enabled','order_start_id','targets_json','delivery_mode','interval_minutes','updated_by','updated_at','last_worker_at','last_report_scan_at'],
            'app_notification_queue' => ['id','delivery_key','channel','event_code','source_id','target_key','destination','target_label','message_text','attachment_path','attachment_name','scheduled_at','status','attempts','claimed_at','sent_at','last_error','created_by','created_at'],
        ];
        foreach ($required as $table => $columns) {
            if (!$this->db->table_exists($table) || array_diff($columns, $this->db->list_fields($table))) return false;
        }
        $unique = $this->db->query("SHOW INDEX FROM app_notification_queue WHERE Key_name='uq_notification_delivery'")->result_array();
        $primary = $this->db->query("SHOW INDEX FROM app_notification_rule WHERE Key_name='PRIMARY'")->result_array();
        $this->schemaReady = count($unique) === 1 && (int)$unique[0]['Non_unique'] === 0
            && $unique[0]['Column_name'] === 'delivery_key'
            && array_column($primary, 'Column_name') === ['channel','event_code'];
        return $this->schemaReady;
    }

    public function allowed(string $event = ''): bool
    {
        $ci =& get_instance();
        $ci->load->library('Feature_gate');
        $features = ['AUTOMATION_MESSAGING'];
        if ($event !== '') $features[] = [
            'SELF_ORDER' => 'SELF_ORDER', 'ONLINE_ORDER' => 'ONLINE_ORDER',
            'POS_ORDER_INCOMING' => 'POS_WEB',
            'GRABFOOD_STOCK_MISMATCH' => 'ONLINE_ORDER',
            'DIVISION_REQUEST' => 'PROCUREMENT', 'DAILY_SALES' => 'SALES_REPORTING',
            'PROCUREMENT_PENDING' => 'PROCUREMENT', 'POS_CASHIER_SESSION_HEALTH' => 'POS_WEB',
            'FINANCE_PAYABLE_DUE' => 'FINANCE_ADVANCED', 'CASH_RECONCILIATION_ALERT' => 'FINANCE_ADVANCED',
            'ATTENDANCE_MISSING_CHECKIN' => 'ATTENDANCE', 'ATTENDANCE_MISSING_CHECKOUT' => 'ATTENDANCE',
            'ATTENDANCE_PENDING_REQUEST' => 'ATTENDANCE',
            'INVENTORY_MISMATCH' => 'INVENTORY_RECON', 'STOCK_DEFICIT_ACTIVE' => 'INVENTORY_RECON',
            'STOCKOUT_ACTIVE' => 'INVENTORY_WAREHOUSE', 'STAGNANT_STOCK' => 'INVENTORY_WAREHOUSE',
            'NEAR_EXPIRY' => 'INVENTORY_WAREHOUSE', 'STOCK_ADJUSTMENT_POSTED' => 'INVENTORY_RECON',
            'POS_AVAILABILITY_HEALTH' => 'POS_WEB', 'POS_STOCK_COMMIT_HEALTH' => 'POS_WEB',
            'INVENTORY_NEGATIVE_STOCK' => 'INVENTORY_RECON', 'INVENTORY_USAGE_SPIKE' => 'INVENTORY_RECON',
            'INVENTORY_WASTE_SPIKE' => 'INVENTORY_RECON', 'INVENTORY_UNMATCHED_CONSUMPTION' => 'POS_WEB',
            'INVENTORY_OPNAME_PENDING' => 'INVENTORY_RECON',
        ][$event] ?? '__UNKNOWN__';
        foreach ($features as $feature) {
            if (empty($ci->feature_gate->decision($feature, ['source' => 'module_notification'])['allowed'])) return false;
        }
        return true;
    }

    public function available_targets(string $channel, bool $include_unavailable = false): array
    {
        $result = [];
        if ($channel === 'WA' && $this->db->table_exists('wa_group_map')) {
            // is_active controls inbound bot replies, not outbound module notifications.
            foreach ($this->db->from('wa_group_map')->order_by('group_name', 'ASC')->order_by('id', 'ASC')->get()->result_array() as $row) {
                if (preg_match('/\A[0-9-]+@g\.us\z/D', (string)$row['group_jid'])) {
                    $result['group:' . (int)$row['id']] = ['destination' => $row['group_jid'], 'label' => $row['group_name']];
                } elseif ($include_unavailable) {
                    // Display-only: validation and workers always use the default sendable list.
                    $result['group:' . (int)$row['id']] = ['destination' => '', 'label' => $row['group_name'], 'unavailable' => true];
                }
            }
        } elseif ($channel === 'TELEGRAM' && $this->db->table_exists('tg_target')) {
            foreach ($this->db->from('tg_target')->where('is_active', 1)->get()->result_array() as $row) {
                if (preg_match('/\A-?[0-9]{1,20}\z/D', (string)$row['chat_id'])) {
                    $result['chat:' . (int)$row['id']] = ['destination' => (string)$row['chat_id'], 'label' => $row['title']];
                }
            }
        }
        return $result;
    }

    public function rules(string $channel): array
    {
        $rules = [];
        foreach (Module_notification::events($channel) as $event => $title) {
            [$mode, $minutes] = $this->default_delivery_policy($event);
            $rules[$event] = ['is_enabled' => 0, 'order_start_id' => 0, 'targets' => [], 'delivery_mode'=>$mode,'interval_minutes'=>$minutes,'title' => $title];
        }
        if (!$this->ready()) return $rules;
        foreach ($this->db->from('app_notification_rule')->where('channel', $channel)->get()->result_array() as $row) {
            $event = (string)$row['event_code'];
            if (!isset($rules[$event])) continue;
            $targets = json_decode((string)$row['targets_json'], true);
            $rules[$event] = array_merge($rules[$event], $row, ['targets' => is_array($targets) ? $targets : []]);
        }
        return $rules;
    }

    private function lock(string $channel): bool
    {
        $row = $this->db->query('SELECT GET_LOCK(?, 0) AS acquired', [$this->lock_name($channel)])->row_array();
        return (int)($row['acquired'] ?? 0) === 1;
    }

    private function lock_name(string $channel): string
    {
        return 'finance-notify:' . substr(hash('sha256', (string)$this->db->database), 0, 20) . ':' . $channel;
    }

    private function unlock(string $channel): void
    {
        $this->db->query('SELECT RELEASE_LOCK(?)', [$this->lock_name($channel)]);
    }

    public function save_rules(string $channel, array $input, int $actor): void
    {
        if (!Module_notification::validChannel($channel) || !$this->ready() || !$this->allowed()) {
            throw new RuntimeException('Integrasi belum tersedia. Periksa lisensi dan migrasi notifikasi.');
        }
        $available = $this->available_targets($channel);
        $prepared = [];
        foreach (Module_notification::events($channel) as $event => $title) {
            $row = is_array($input[$event] ?? null) ? $input[$event] : [];
            if (isset($row['phones']) && !is_string($row['phones'])) throw new InvalidArgumentException('Nomor tujuan harus berupa teks.');
            $targets = Module_notification::targets($row['targets'] ?? [], (string)($row['phones'] ?? ''), $available, $channel);
            $enabled = ($row['enabled'] ?? '') === '1';
            if ($enabled && (!$targets || !$this->allowed($event))) {
                throw new InvalidArgumentException($title . ': pilih tujuan terdaftar yang tersedia dan pastikan modul termasuk dalam lisensi.');
            }
            if ($enabled && $channel === 'WA' && !$this->personal_enabled() && $this->has_phones($targets)) {
                throw new InvalidArgumentException('Pengiriman WA pribadi masih dikunci untuk perlindungan akun. Pilih grup WA; pembukaan kanal pribadi memerlukan review terpisah.');
            }
            $prepared[$event] = ['enabled' => $enabled, 'targets' => $targets];
        }
        if (!$this->lock($channel)) throw new RuntimeException('Pengiriman sedang berjalan. Coba simpan kembali sebentar lagi.');
        if (!$this->db->trans_begin()) {
            $this->unlock($channel);
            throw new RuntimeException('Pengaturan belum dapat disimpan. Coba kembali.');
        }
        try {
            $old = $this->rules($channel);
            $max = $this->db->query('SELECT COALESCE(MAX(id), 0) AS last_id FROM pos_order')->row_array();
            foreach ($prepared as $event => $row) {
                // No retroactive broadcasts on enable or recipient change. A plain save preserves pending work.
                $changed = empty($old[$event]['is_enabled']) || $old[$event]['targets'] !== $row['targets'];
                $start = $row['enabled'] && $changed ? (int)$max['last_id'] : (int)$old[$event]['order_start_id'];
                $isReport = $this->report_event($event) || $event === 'ATTENDANCE_PENDING_REQUEST';
                $resetScan = $isReport && $changed ? ',last_report_scan_at=NULL' : '';
                $ok = $this->db->query('INSERT INTO app_notification_rule (channel,event_code,is_enabled,order_start_id,targets_json,updated_by,updated_at) VALUES (?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled),order_start_id=VALUES(order_start_id),targets_json=VALUES(targets_json),updated_by=VALUES(updated_by),updated_at=NOW()' . $resetScan, [
                    $channel, $event, $row['enabled'] ? 1 : 0, $start,
                    json_encode($row['targets'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $actor ?: null,
                ]);
                if (!$ok) throw new RuntimeException('Pengaturan belum tersimpan. Coba kembali.');
            }
            if (!$this->db->trans_status()) throw new RuntimeException('Pengaturan belum tersimpan. Coba kembali.');
            if (!$this->db->trans_commit()) throw new RuntimeException('Pengaturan belum tersimpan. Coba kembali.');
        } catch (Throwable $error) {
            $this->db->trans_rollback();
            throw $error;
        } finally {
            $this->unlock($channel);
        }
    }

    private function default_delivery_policy(string $event): array
    {
        if (in_array($event, ['SELF_ORDER','ONLINE_ORDER','POS_ORDER_INCOMING','DIVISION_REQUEST','DAILY_SALES'], true)) return ['REALTIME', 15];
        if (in_array($event, ['ATTENDANCE_MISSING_CHECKOUT','ATTENDANCE_MISSING_CHECKIN'], true)) return ['PERIODIC', 30];
        if (in_array($event, ['ATTENDANCE_PENDING_REQUEST','GRABFOOD_STOCK_MISMATCH','STOCK_DEFICIT_ACTIVE','STOCKOUT_ACTIVE','STOCK_ADJUSTMENT_POSTED','POS_AVAILABILITY_HEALTH','POS_STOCK_COMMIT_HEALTH','INVENTORY_NEGATIVE_STOCK','INVENTORY_UNMATCHED_CONSUMPTION','PROCUREMENT_PENDING','POS_CASHIER_SESSION_HEALTH','FINANCE_PAYABLE_DUE','CASH_RECONCILIATION_ALERT'], true)) return ['PERIODIC', 60];
        return ['PERIODIC', 1440];
    }

    public function save_center_settings(array $input, int $actor): void
    {
        if (!$this->ready() || !$this->allowed()) throw new RuntimeException('Skema atau lisensi notifikasi belum siap.');
        $prepared=[];
        foreach (['WA','TELEGRAM'] as $channel) {
            $available=$this->available_targets($channel);
            foreach (Module_notification::events($channel) as $event=>$title) {
                $row=is_array($input[$channel][$event] ?? null)?$input[$channel][$event]:[];
                $mode=strtoupper(trim((string)($row['mode'] ?? 'REALTIME')));
                $minutes=(int)($row['interval'] ?? 15);
                if (!in_array($mode,['REALTIME','PERIODIC'],true) || !in_array($minutes,[5,10,15,30,60,120,240,1440],true)) throw new InvalidArgumentException($title . ': mode atau interval tidak valid.');
                $targets=Module_notification::targets($row['targets'] ?? [], '', $available, $channel);
                $enabled=($row['enabled'] ?? '')==='1';
                if ($enabled && (!$targets || !$this->allowed($event))) throw new InvalidArgumentException($channel . ' · ' . $title . ': aktifkan hanya jika modul berlisensi dan tujuan valid sudah dipilih.');
                $prepared[$channel][$event]=['enabled'=>$enabled,'mode'=>$mode,'interval'=>$minutes,'targets'=>$targets];
            }
        }
        $locked=[];
        foreach (['WA','TELEGRAM'] as $channel) {
            if (!$this->lock($channel)) { foreach ($locked as $held) $this->unlock($held); throw new RuntimeException('Worker notifikasi sedang berjalan. Coba simpan kembali sebentar lagi.'); }
            $locked[]=$channel;
        }
        if (!$this->db->trans_begin()) { foreach ($locked as $held) $this->unlock($held); throw new RuntimeException('Pengaturan belum dapat disimpan.'); }
        try {
            $maxRow=$this->db->query('SELECT COALESCE(MAX(id),0) AS last_id FROM pos_order')->row_array();
            $max=(int)($maxRow['last_id'] ?? 0);
            foreach ($prepared as $channel=>$events) foreach ($events as $event=>$row) {
                $old=$this->rules($channel)[$event] ?? [];
                $changed=empty($old['is_enabled']) || $old['targets']!==$row['targets'];
                $orderStart=$row['enabled'] && $changed ? $max : (int)($old['order_start_id'] ?? 0);
                $resetScan=($this->report_event($event) || $event==='ATTENDANCE_PENDING_REQUEST') && $changed ? ',last_report_scan_at=NULL' : '';
                $ok=$this->db->query('INSERT INTO app_notification_rule (channel,event_code,is_enabled,order_start_id,targets_json,delivery_mode,interval_minutes,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled),order_start_id=VALUES(order_start_id),targets_json=VALUES(targets_json),delivery_mode=VALUES(delivery_mode),interval_minutes=VALUES(interval_minutes),updated_by=VALUES(updated_by),updated_at=NOW()' . $resetScan, [
                    $channel,$event,$row['enabled']?1:0,$orderStart,json_encode($row['targets'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$row['mode'],$row['interval'],$actor?:null,
                ]);
                if (!$ok) throw new RuntimeException('Pengaturan ' . $channel . ' gagal disimpan.');
            }
            if (!$this->db->trans_status() || !$this->db->trans_commit()) throw new RuntimeException('Pengaturan belum tersimpan.');
        } catch (Throwable $error) { $this->db->trans_rollback(); throw $error; }
        finally { foreach ($locked as $held) $this->unlock($held); }
    }

    private function personal_enabled(): bool
    {
        // Preserve Whatsapp::PERSONAL_OUTBOUND_ENABLED=false: account-protection policy,
        // not an invitation to bypass it through a new module or an invented env switch.
        return false;
    }

    private function has_phones(array $targets): bool
    {
        foreach ($targets as $key => $_) if (strpos($key, 'phone:') === 0) return true;
        return false;
    }

    private function channel_enabled(string $channel): bool
    {
        if ($channel === 'TELEGRAM') {
            $ci =& get_instance();
            $ci->load->model('Telegram_model');
            return $ci->Telegram_model->ready() && $ci->Telegram_model->is_enabled();
        }
        return $channel === 'WA';
    }

    public function enabled_channels(string $event = 'DIVISION_REQUEST'): array
    {
        if (!$this->ready() || !$this->allowed($event)) return [];
        $channels = [];
        foreach (['WA', 'TELEGRAM'] as $channel) {
            $rule = $this->rules($channel)[$event] ?? [];
            if (!empty($rule['is_enabled']) && $this->live_targets($channel, $rule) && $this->channel_enabled($channel)) $channels[] = $channel;
        }
        return $channels;
    }

    private function live_targets(string $channel, array $rule): array
    {
        $available = $this->available_targets($channel);
        $result = [];
        foreach ($rule['targets'] as $key => $target) {
            if ($channel === 'WA' && $this->personal_enabled() && preg_match('/\Aphone:([1-9][0-9]{7,14})\z/D', $key, $match)) {
                if (($target['destination'] ?? '') === $match[1]) $result[$key] = $target;
            } elseif (isset($available[$key]) && $available[$key]['destination'] === ($target['destination'] ?? null)) {
                $result[$key] = $target;
            }
        }
        return $result;
    }

    public function enqueue_division(string $channel, array $detail, int $actor, array $attachment = []): array
    {
        if (!in_array($channel, $this->enabled_channels(), true)) throw new RuntimeException('Kanal notifikasi ini belum diaktifkan atau tujuannya sudah tidak aktif.');
        $header = $detail['header'];
        if (!in_array(strtoupper((string)$header['status']), ['SUBMITTED', 'VERIFIED'], true)) {
            throw new RuntimeException('Hanya pengajuan terkirim atau terverifikasi yang dapat dibagikan.');
        }
        $id = (int)$header['id'];
        $message = Module_notification::message('DIVISION_REQUEST', $header, $detail['lines'], $this->notification_url('procurement/division-po-sr/detail/' . $id));
        // PDF is a distinct delivery revision from the legacy text-only
        // notification, but remains idempotent when the same button is clicked again.
        // Permit one corrected PDF after the old stock-less template, while
        // preserving deduplication for repeated clicks on the corrected version.
        $revision = hash('sha256', $message . '|' . (!empty($attachment['name']) ? 'pdf-v2-stock' : 'text-v1'));
        $rule = $this->rules($channel)['DIVISION_REQUEST'];
        $count = 0;
        foreach ($this->live_targets($channel, $rule) as $key => $target) {
            $count += $this->enqueue($channel, 'DIVISION_REQUEST', $id, $key, $target, $message, $actor, $revision, $attachment);
        }
        return ['ok' => true, 'message' => $count > 0
            ? 'Pengajuan masuk antrean ' . $channel . '. Status kirim tersedia di pengaturan kanal.'
            : 'Pengajuan yang sama sudah tercatat di antrean. Tidak dikirim ganda; periksa status di pengaturan kanal.'];
    }

    public function enqueue_daily_sales(array $filters, string $outletName, string $snapshot, int $actor, array $attachment): array
    {
        require_once APPPATH . 'libraries/Daily_sales_pdf.php';
        $filters = Daily_sales_pdf::filters($filters['date'] ?? null, $filters['outlet_id'] ?? null);
        if (!preg_match('/\A[a-f0-9]{64}\z/D', $snapshot)) throw new InvalidArgumentException('Snapshot laporan tidak valid.');
        Daily_sales_pdf::assertAttachment($attachment);
        if (!$this->lock('WA')) throw new RuntimeException('Pengiriman WA sedang berjalan. Coba kembali sebentar lagi.');
        try {
            if (!in_array('WA', $this->enabled_channels('DAILY_SALES'), true)) {
                throw new RuntimeException('Aktifkan Daily Sales (PDF) dan pilih grup penerima di pengaturan WA terlebih dahulu.');
            }
            $message = "Daily Sales POS\nTanggal: " . $filters['date'] . "\nOutlet: " . Module_notification::clean($outletName)
                . "\nPDF sesuai snapshot laporan saat tombol Kirim WA ditekan.\nBuka laporan (perlu login): "
                . $this->notification_url('pos/reports/daily-sales?' . http_build_query($filters));
            $revision = hash('sha256', 'daily-sales-pdf-v1|' . json_encode($filters) . '|' . $snapshot);
            $count = 0;
            foreach ($this->live_targets('WA', $this->rules('WA')['DAILY_SALES']) as $key => $target) {
                $count += $this->enqueue('WA', 'DAILY_SALES', (int)str_replace('-', '', $filters['date']), $key, $target, $message, $actor, $revision, $attachment);
            }
            return ['message' => $count > 0
                ? 'PDF Daily Sales masuk antrean WA. Periksa status pengiriman di pengaturan WA.'
                : 'PDF dengan data yang sama sudah tercatat. Tidak dikirim ganda; periksa status di pengaturan WA.'];
        } finally {
            $this->unlock('WA');
        }
    }

    private function enqueue(string $channel, string $event, int $id, string $key, array $target, string $message, int $actor = 0, string $revision = '', array $attachment = []): int
    {
        $rule=$this->rules($channel)[$event] ?? [];
        $scheduledAt=null;
        if (($rule['delivery_mode'] ?? 'REALTIME')==='PERIODIC' && !$this->report_event($event)) {
            $minutes=max(5,(int)($rule['interval_minutes'] ?? 30));
            $step=$minutes*60;
            $scheduledAt=date('Y-m-d H:i:s',(intdiv(time(),$step)+1)*$step);
        }
        $ok = $this->db->query("INSERT INTO app_notification_queue (delivery_key,channel,event_code,source_id,target_key,destination,target_label,message_text,attachment_path,attachment_name,scheduled_at,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE message_text=IF(status='PENDING', VALUES(message_text), message_text), attachment_path=IF(status='PENDING', VALUES(attachment_path), attachment_path), attachment_name=IF(status='PENDING', VALUES(attachment_name), attachment_name)", [
            Module_notification::key($channel, $event, $id, $key, $revision), $channel, $event, $id, $key,
            $target['destination'], mb_substr($target['label'], 0, 190), $message,
            $attachment['path'] ?? null, $attachment['name'] ?? null, $scheduledAt, $actor ?: null,
        ]);
        if (!$ok) throw new RuntimeException('Notifikasi belum masuk antrean. Coba kembali.');
        return $this->db->affected_rows() === 1 ? 1 : 0;
    }

    public function recent(string $channel): array
    {
        if (!$this->ready()) return [];
        return $this->db->select('id,event_code,source_id,target_label,status,last_error,created_at,sent_at')->from('app_notification_queue')->where('channel', $channel)->order_by('id', 'DESC')->limit(30)->get()->result_array();
    }

    public function retry(string $channel, int $id): void
    {
        if (!$this->ready() || !$this->allowed()) throw new RuntimeException('Integrasi belum tersedia.');
        // UNKNOWN may already have reached its recipient. Never automatically resend it.
        $this->db->where('id', $id)->where('channel', $channel)->where('status', 'FAILED')
            ->update('app_notification_queue', ['status' => 'PENDING', 'last_error' => null]);
        if ($this->db->affected_rows() !== 1) throw new RuntimeException('Hanya pesan gagal yang pasti belum terkirim yang dapat dicoba kembali.');
    }

    private function discover_orders(string $channel): int
    {
        $count = 0;
        foreach (['SELF_ORDER' => 'SELF_ORDER', 'ONLINE_ORDER' => 'DELIVERY', 'POS_ORDER_INCOMING' => 'CASHIER'] as $event => $orderChannel) {
            $rule = $this->rules($channel)[$event];
            if (empty($rule['is_enabled']) || !$this->allowed($event)) continue;
            foreach ($this->live_targets($channel, $rule) as $key => $target) {
                $statusFilter=$event==='POS_ORDER_INCOMING' ? "o.status IN ('CONFIRMED','PAID_PARTIAL','PAID','IN_KITCHEN','READY','SERVED')" : "o.status NOT IN ('VOID','CANCELLED','REJECTED','REFUND_FULL')";
                $rows = $this->db->query("SELECT o.*, po.outlet_name, COALESCE(NULLIF(o.customer_name,''),cm.member_name) AS notification_customer_name FROM pos_order o LEFT JOIN pos_outlet po ON po.id=o.outlet_id LEFT JOIN crm_member cm ON cm.id=o.member_id WHERE o.order_channel=? AND o.id>? AND {$statusFilter} AND EXISTS (SELECT 1 FROM pos_order_line l WHERE l.order_id=o.id AND l.qty>0 AND l.line_status NOT IN ('VOID','REFUNDED_FULL')) AND NOT EXISTS (SELECT 1 FROM app_notification_queue q WHERE q.channel=? AND q.event_code=? AND q.source_id=o.id AND q.target_key=?) ORDER BY o.id LIMIT 30", [$orderChannel, (int)$rule['order_start_id'], $channel, $event, $key])->result_array();
                foreach ($rows as $header) {
                    $id = (int)$header['id'];
                    $lines = $this->db->select('l.id AS order_line_id,COALESCE(b.bundle_name,p.product_name,\'Item\') AS product_name,l.qty,u.code AS uom_code', false)
                        ->from('pos_order_line l')->join('mst_product p', 'p.id=l.product_id', 'left')->join('mst_uom u','u.id=l.uom_id','left')
                        ->join('pos_product_bundle b', 'b.id=l.bundle_id', 'left')->where('l.order_id', $id)
                        ->where('l.line_type !=', 'BUNDLE_ITEM')->where('l.line_status !=', 'VOID')
                        ->order_by('l.id')->limit(13)->get()->result_array();
                    if($lines && $this->db->table_exists('pos_order_line_extra')){
                        $lineIds=array_values(array_filter(array_map(static fn(array $line):int=>(int)$line['order_line_id'],$lines)));
                        if($lineIds){
                            $extras=$this->db->select('x.order_line_id,x.qty,x.notes,e.extra_name')->from('pos_order_line_extra x')
                                ->join('mst_extra e','e.id=x.extra_id','left')->where_in('x.order_line_id',$lineIds)->where('x.qty >',0)
                                ->order_by('x.order_line_id','ASC')->order_by('x.line_no','ASC')->get()->result_array();
                            $extraMap=[];
                            foreach($extras as $extra) $extraMap[(int)$extra['order_line_id']][]=[
                                'name'=>(string)($extra['extra_name']??'Extra'),'qty'=>(float)($extra['qty']??1),'notes'=>(string)($extra['notes']??''),
                            ];
                            foreach($lines as &$line) $line['extras']=$extraMap[(int)$line['order_line_id']]??[];
                            unset($line);
                        }
                    }
                    $url = $this->notification_url(match($event) {'SELF_ORDER' => 'pos/self-order/orders', 'ONLINE_ORDER' => 'pos/online-food/orders', default => 'pos/reports/sales/' . $id});
                    $count += $this->enqueue($channel, $event, $id, $key, $target, Module_notification::message($event, $header, $lines, $url));
                }
            }
        }
        return $count;
    }

    private function report_event(string $event): bool
    {
        return in_array($event, [
            'ATTENDANCE_MISSING_CHECKIN','ATTENDANCE_MISSING_CHECKOUT','ATTENDANCE_PENDING_REQUEST',
            'GRABFOOD_STOCK_MISMATCH',
            'INVENTORY_MISMATCH','STOCK_DEFICIT_ACTIVE','STOCKOUT_ACTIVE','STAGNANT_STOCK','NEAR_EXPIRY','STOCK_ADJUSTMENT_POSTED',
            'POS_AVAILABILITY_HEALTH','POS_STOCK_COMMIT_HEALTH','INVENTORY_NEGATIVE_STOCK','INVENTORY_USAGE_SPIKE',
            'INVENTORY_WASTE_SPIKE','INVENTORY_UNMATCHED_CONSUMPTION','INVENTORY_OPNAME_PENDING',
            'PROCUREMENT_PENDING','POS_CASHIER_SESSION_HEALTH','FINANCE_PAYABLE_DUE','CASH_RECONCILIATION_ALERT',
        ], true);
    }

    private function enqueue_report(string $channel, string $event, int $sourceId, string $revision, string $message): int
    {
        $rule = $this->rules($channel)[$event] ?? [];
        if (empty($rule['is_enabled']) || !$this->allowed($event)) return 0;
        $count = 0;
        foreach ($this->live_targets($channel, $rule) as $key => $target) {
            $count += $this->enqueue($channel, $event, max(1, $sourceId), $key, $target, $message, 0, $revision);
        }
        return $count;
    }

    public function enqueue_grabfood_stock_alert(int $checkId): int
    {
        if($checkId<=0||!$this->db->table_exists('pos_grabfood_stock_check_line'))return 0;
        $check=$this->db->select('c.store_id,s.store_label')->from('pos_grabfood_stock_check c')
            ->join('pos_grabfood_store s','s.id=c.store_id','inner')->where('c.id',$checkId)->limit(1)->get()->row_array();
        if(!$check)return 0;
        $rows=$this->db->select('grab_item_name,grab_status,system_status')->from('pos_grabfood_stock_check_line')
            ->where('check_id',$checkId)->where('result_status','MISMATCH')->where('is_new_mismatch',1)
            ->order_by('grab_item_name','ASC')->limit(30)->get()->result_array();
        if(!$rows)return 0;
        $statusLabel=['AVAILABLE'=>'tersedia','OUT_OF_STOCK'=>'habis'];$lines=[];
        foreach($rows as $row)$lines[]='- '.(string)$row['grab_item_name'].': POS '.($statusLabel[$row['system_status']]??$row['system_status']).' · Grab '.($statusLabel[$row['grab_status']]??$row['grab_status']);
        $url=$this->notification_url('pos/grabfood-stock?store_id='.(int)$check['store_id']);
        $message="SELISIH STOK GRABFOOD BARU\nToko: ".(string)$check['store_label']."\nItem baru berbeda: ".count($rows)."\n".implode("\n",$lines).(count($rows)>=30?"\n... rincian lainnya ada di halaman audit":"")."\n\n".$url;
        $revision=substr(hash('sha256',json_encode(array_map(static fn(array $r):array=>[$r['grab_item_name'],$r['grab_status'],$r['system_status']],$rows),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)),0,24);
        return $this->enqueue_report('WA','GRABFOOD_STOCK_MISMATCH',$checkId,$revision,$message)
            +$this->enqueue_report('TELEGRAM','GRABFOOD_STOCK_MISMATCH',$checkId,$revision,$message);
    }

    private function report_inventory(string $channel, string $date): int
    {
        $queued = 0;
        $dateId = (int)str_replace('-', '', $date);
        $rules=$this->rules($channel);
        $due=[];
        foreach ([
            'INVENTORY_MISMATCH','STOCK_DEFICIT_ACTIVE','STOCKOUT_ACTIVE','STAGNANT_STOCK','NEAR_EXPIRY','STOCK_ADJUSTMENT_POSTED',
            'POS_AVAILABILITY_HEALTH','POS_STOCK_COMMIT_HEALTH','INVENTORY_NEGATIVE_STOCK','INVENTORY_USAGE_SPIKE',
            'INVENTORY_WASTE_SPIKE','INVENTORY_UNMATCHED_CONSUMPTION','INVENTORY_OPNAME_PENDING','PROCUREMENT_PENDING','POS_CASHIER_SESSION_HEALTH',
        ] as $event) {
            $rule=$rules[$event] ?? [];
            $last=strtotime((string)($rule['last_report_scan_at'] ?? '')) ?: 0;
            $minimum=in_array($event,['INVENTORY_MISMATCH','INVENTORY_USAGE_SPIKE','INVENTORY_WASTE_SPIKE'],true)?15:5;
            $interval=($rule['delivery_mode'] ?? 'PERIODIC')==='REALTIME' ? max($minimum,(int)($rule['interval_minutes'] ?? $minimum)) : max(5,(int)($rule['interval_minutes'] ?? 60));
            if (!empty($rule['is_enabled']) && $this->allowed($event) && time()-$last >= $interval*60) $due[$event]=true;
        }
        if (!$due) return 0;
        $revisionFor=static function(string $event)use($rules):string{
            $rule=$rules[$event] ?? [];
            $minimum=in_array($event,['INVENTORY_MISMATCH','INVENTORY_USAGE_SPIKE','INVENTORY_WASTE_SPIKE'],true)?15:5;
            $minutes=($rule['delivery_mode'] ?? 'PERIODIC')==='REALTIME' ? max($minimum,(int)($rule['interval_minutes'] ?? $minimum)) : max(5,(int)($rule['interval_minutes'] ?? 60));
            $slot=(int)floor(time()/($minutes*60));
            return date('Y-m-d') . '|slot:' . $slot;
        };
        $url = $this->notification_url('inventory/stock/health');

        if (isset($due['STOCK_DEFICIT_ACTIVE']) && $this->db->table_exists('inv_stock_deficit')) {
            $row = $this->db->query("SELECT COUNT(*) AS rows_count, COALESCE(SUM(qty_remaining),0) AS qty, COALESCE(SUM(estimated_total_value),0) AS value_total FROM inv_stock_deficit WHERE status='OPEN' AND qty_remaining > 0.0001")->row_array();
            if ((int)($row['rows_count'] ?? 0) > 0) {
                $details=$this->db->query("SELECT d.stock_domain,d.destination_type,d.qty_remaining,d.estimated_total_value,COALESCE(i.item_name,m.material_name,c.component_name,'Barang tidak diketahui') item_name,od.name division_name,cu.code content_uom FROM inv_stock_deficit d LEFT JOIN mst_item i ON i.id=d.item_id LEFT JOIN mst_material m ON m.id=d.material_id LEFT JOIN mst_component c ON c.id=d.component_id LEFT JOIN mst_operational_division od ON od.id=d.division_id LEFT JOIN mst_uom cu ON cu.id=d.content_uom_id WHERE d.status='OPEN' AND d.qty_remaining>0.0001 ORDER BY d.estimated_total_value DESC,d.deficit_date DESC,d.id DESC LIMIT 30")->result_array();
                $lines=[]; $usedBytes=200;
                foreach($details as $deficit){
                    $place=trim((string)($deficit['division_name']??'').' / '.(string)$deficit['destination_type'],' /');
                    $line='- '.($deficit['stock_domain']==='COMPONENT'?'Component':'Bahan baku').': '.$deficit['item_name'];
                    if($place!=='') $line.=' | '.$place;
                    $line.=' | sisa '.number_format((float)$deficit['qty_remaining'],2,',','.').' '.(string)($deficit['content_uom']??'');
                    $line.=' | nilai Rp '.number_format((float)$deficit['estimated_total_value'],2,',','.');
                    if($usedBytes+strlen($line)+100>3500) break;
                    $lines[]=$line; $usedBytes+=strlen($line)+1;
                }
                $more=max(0,(int)$row['rows_count']-count($lines));
                $text = "DEFISIT STOK AKTIF\n" . (int)$row['rows_count'] . ' profil terbuka; estimasi nilai Rp ' . number_format((float)$row['value_total'], 2, ',', '.') . "\n\nRincian:\n".implode("\n",$lines).($more>0?"\n... dan {$more} profil lainnya":"")."\n\n" . $url;
                $queued += $this->enqueue_report($channel, 'STOCK_DEFICIT_ACTIVE', $dateId, $revisionFor('STOCK_DEFICIT_ACTIVE'), $text);
            }
        }

        if (isset($due['STOCKOUT_ACTIVE']) && $this->db->table_exists('pos_product_availability_cache')) {
            $row = $this->db->query("SELECT COUNT(DISTINCT CASE WHEN c.availability_status='OUT' THEN c.product_id END) AS out_count, COUNT(DISTINCT CASE WHEN c.availability_status='LIMITED' THEN c.product_id END) AS limited_count, COUNT(*) AS outlet_rows FROM pos_product_availability_cache c JOIN mst_product p ON p.id=c.product_id AND p.is_active=1 WHERE c.availability_status IN ('OUT','LIMITED') AND c.is_dirty=0")->row_array();
            if ((int)($row['out_count'] ?? 0) + (int)($row['limited_count'] ?? 0) > 0) {
                $products=$this->db->query("SELECT p.product_code,p.product_name,o.outlet_name,c.availability_status,c.estimated_available_qty,u.code uom_code,c.bottleneck_kind,c.bottleneck_name_snapshot,c.main_missing_count,c.optional_missing_count FROM pos_product_availability_cache c JOIN mst_product p ON p.id=c.product_id AND p.is_active=1 JOIN pos_outlet o ON o.id=c.outlet_id LEFT JOIN mst_uom u ON u.id=c.uom_id WHERE c.availability_status IN ('OUT','LIMITED') AND c.is_dirty=0 ORDER BY c.availability_status,p.product_name,o.outlet_name LIMIT 25")->result_array();
                if ($products) {
                    $lines=[]; $usedBytes=220;
                    foreach($products as $product){
                        $state=$product['availability_status']==='OUT'?'HABIS':'TERBATAS';
                        $line='- '.$state.': '.$product['product_name'].' ('.$product['product_code'].') | Outlet: '.$product['outlet_name'];
                        $line.=' | Estimasi: '.number_format((float)$product['estimated_available_qty'],2,',','.').' '.(string)($product['uom_code']??'');
                        if(!empty($product['bottleneck_name_snapshot'])) $line.=' | Kendala: '.$product['bottleneck_name_snapshot'];
                        if((int)$product['main_missing_count']>0 || (int)$product['optional_missing_count']>0) $line.=' | Komponen kurang: '.(int)$product['main_missing_count'].' utama, '.(int)$product['optional_missing_count'].' opsional';
                        if($usedBytes+strlen($line)+100>3500) break;
                        $lines[]=$line;
                        $usedBytes+=strlen($line)+1;
                    }
                    $omitted=max(0,(int)$row['outlet_rows']-count($lines));
                    $text="Ketersediaan produk POS (produk aktif)\nHabis: ".(int)$row['out_count'].' produk | Terbatas: '.(int)$row['limited_count']." produk\n\n".implode("\n",$lines).($omitted>0?"\n... dan {$omitted} status outlet lainnya":"")."\n\n".$this->notification_url('pos');
                    $queued += $this->enqueue_report($channel, 'STOCKOUT_ACTIVE', $dateId, $revisionFor('STOCKOUT_ACTIVE'), $text);
                }
            }
        }

        if ((isset($due['STAGNANT_STOCK']) || isset($due['NEAR_EXPIRY'])) && $this->db->table_exists('inv_material_fifo_lot') && $this->db->table_exists('inv_component_lot')) {
            $stale = $this->db->query("SELECT COUNT(*) AS lots, COALESCE(SUM(value_balance),0) AS value_total FROM (SELECT qty_balance * unit_cost AS value_balance FROM inv_material_fifo_lot WHERE status='OPEN' AND qty_balance>0.0001 AND receipt_date<=DATE_SUB(?,INTERVAL 30 DAY) UNION ALL SELECT qty_balance * unit_cost AS value_balance FROM inv_component_lot WHERE status='OPEN' AND qty_balance>0.0001 AND receipt_date<=DATE_SUB(?,INTERVAL 30 DAY)) aged_lots", [$date, $date])->row_array();
            if (isset($due['STAGNANT_STOCK']) && (int)($stale['lots'] ?? 0) > 0) {
                $details=$this->db->query("SELECT * FROM (
                    SELECT 'Bahan baku' AS stock_type, COALESCE(NULLIF(m.material_name,''),i.item_name,'Material tidak diketahui') AS item_name, COALESCE(i.item_code,m.material_code,'-') AS item_code, l.lot_no, CASE WHEN l.location_scope='WAREHOUSE' THEN 'Gudang' ELSE COALESCE(l.destination_type,'Divisi') END AS location_name, od.name AS division_name, l.qty_balance AS qty, DATEDIFF(?,l.receipt_date) AS age_days, l.qty_balance*l.unit_cost AS value_balance
                    FROM inv_material_fifo_lot l LEFT JOIN mst_item i ON i.id=l.item_id LEFT JOIN mst_material m ON m.id=l.material_id LEFT JOIN mst_operational_division od ON od.id=l.division_id
                    WHERE l.status='OPEN' AND l.qty_balance>0.0001 AND l.receipt_date<=DATE_SUB(?,INTERVAL 30 DAY)
                    UNION ALL
                    SELECT 'Component', c.component_name, c.component_code, l.lot_no, l.location_type, od.name, l.qty_balance, DATEDIFF(?,l.receipt_date), l.qty_balance*l.unit_cost
                    FROM inv_component_lot l JOIN mst_component c ON c.id=l.component_id LEFT JOIN mst_operational_division od ON od.id=l.division_id
                    WHERE l.status='OPEN' AND l.qty_balance>0.0001 AND l.receipt_date<=DATE_SUB(?,INTERVAL 30 DAY)
                ) aged_lots ORDER BY value_balance DESC, age_days DESC LIMIT 8",[$date,$date,$date,$date])->result_array();
                $lines=[];
                foreach($details as $lot){
                    $location=trim((string)($lot['location_name']??''));
                    if(!empty($lot['division_name'])) $location.=' / '.(string)$lot['division_name'];
                    $lines[]='- '.$lot['stock_type'].': '.$lot['item_name'].' ('.$lot['item_code'].') | Lot '.$lot['lot_no'].' | '.$location.' | qty '.number_format((float)$lot['qty'],2,',','.').' | '.(int)$lot['age_days'].' hari | Rp '.number_format((float)$lot['value_balance'],0,',','.');
                }
                $more=max(0,(int)$stale['lots']-count($lines));
                $text = "Stok lot mengendap (>=30 hari)\n" . (int)$stale['lots'] . ' lot; nilai tercatat sekitar Rp ' . number_format((float)$stale['value_total'], 0, ',', '.') . "\nRincian lot dengan nilai terbesar:\n".implode("\n",$lines).($more>0?"\n... dan {$more} lot lainnya":"")."\n" . $this->notification_url('inventory/stock/health');
                $queued += $this->enqueue_report($channel, 'STAGNANT_STOCK', $dateId, $revisionFor('STAGNANT_STOCK'), $text);
            }
            $expiry = $this->db->query("SELECT COUNT(*) AS lots, COALESCE(SUM(value_balance),0) AS value_total FROM (SELECT qty_balance * unit_cost AS value_balance FROM inv_material_fifo_lot WHERE status='OPEN' AND qty_balance>0.0001 AND expiry_date BETWEEN ? AND DATE_ADD(?,INTERVAL 7 DAY) UNION ALL SELECT qty_balance * unit_cost AS value_balance FROM inv_component_lot WHERE status='OPEN' AND qty_balance>0.0001 AND expiry_date BETWEEN ? AND DATE_ADD(?,INTERVAL 7 DAY)) expiring_lots", [$date, $date, $date, $date])->row_array();
            if (isset($due['NEAR_EXPIRY']) && (int)($expiry['lots'] ?? 0) > 0) {
                $expiring=$this->db->query("SELECT * FROM (
                    SELECT 'Bahan baku' stock_type,COALESCE(NULLIF(m.material_name,''),i.item_name,'Material') item_name,COALESCE(i.item_code,m.material_code,'-') item_code,l.lot_no,l.expiry_date,l.qty_balance qty,l.qty_balance*l.unit_cost value_balance,CASE WHEN l.location_scope='WAREHOUSE' THEN 'Gudang' ELSE COALESCE(l.destination_type,'Divisi') END location_name,od.name division_name
                    FROM inv_material_fifo_lot l LEFT JOIN mst_item i ON i.id=l.item_id LEFT JOIN mst_material m ON m.id=l.material_id LEFT JOIN mst_operational_division od ON od.id=l.division_id
                    WHERE l.status='OPEN' AND l.qty_balance>0.0001 AND l.expiry_date BETWEEN ? AND DATE_ADD(?,INTERVAL 7 DAY)
                    UNION ALL
                    SELECT 'Component',c.component_name,c.component_code,l.lot_no,l.expiry_date,l.qty_balance,l.qty_balance*l.unit_cost,l.location_type,od.name
                    FROM inv_component_lot l JOIN mst_component c ON c.id=l.component_id LEFT JOIN mst_operational_division od ON od.id=l.division_id
                    WHERE l.status='OPEN' AND l.qty_balance>0.0001 AND l.expiry_date BETWEEN ? AND DATE_ADD(?,INTERVAL 7 DAY)
                ) expiring ORDER BY expiry_date,value_balance DESC LIMIT 10",[$date,$date,$date,$date])->result_array();
                $lines=[]; foreach($expiring as $lot){$place=trim((string)$lot['location_name'].' / '.(string)($lot['division_name']??''),' /');$lines[]='- '.$lot['stock_type'].': '.$lot['item_name'].' ('.$lot['item_code'].') | Lot '.$lot['lot_no'].' | '.$place.' | '.number_format((float)$lot['qty'],2,',','.').' | kedaluwarsa '.date('d-m-Y',strtotime((string)$lot['expiry_date'])).' | Rp '.number_format((float)$lot['value_balance'],0,',','.');}
                $text = "Stok lot mendekati kedaluwarsa (7 hari)\n" . (int)$expiry['lots'] . ' lot; nilai tercatat sekitar Rp ' . number_format((float)$expiry['value_total'], 0, ',', '.') . "\nRincian terdekat:\n".implode("\n",$lines).((int)$expiry['lots']>count($lines)?"\n... dan ".((int)$expiry['lots']-count($lines)).' lot lainnya':'')."\n" . $this->notification_url('inventory/stock/health');
                $queued += $this->enqueue_report($channel, 'NEAR_EXPIRY', $dateId, $revisionFor('NEAR_EXPIRY'), $text);
            }
        }

        if (isset($due['INVENTORY_MISMATCH']) && $this->db->table_exists('inv_stock_period')) {
            $ci =& get_instance();
            $ci->load->model('Inventory_control_model');
            $summary = $ci->Inventory_control_model->inventory_health_summary(substr($date, 0, 7) . '-01');
            $material = $summary['material'] ?? [];
            $component = $summary['component'] ?? [];
            $mismatchCount = (int)($material['mismatch_rows'] ?? 0) + (int)($component['mismatch_rows'] ?? 0);
            if ($mismatchCount > 0) {
                $healthRows=$ci->Inventory_control_model->list_inventory_health_rows(['month'=>substr($date,0,7).'-01'],12,0);
                $details=[];
                foreach($healthRows as $issue) $details[]='- '.$issue['stock_domain'].': '.$issue['inventory_name'].' / '.$issue['division_name'].' | stok '.number_format((float)$issue['stock_qty'],2,',','.').' vs lot '.number_format((float)$issue['lot_qty'],2,',','.').' '.$issue['uom_code'].' | gap '.number_format((float)$issue['qty_gap'],2,',','.').' | Rp '.number_format((float)$issue['value_gap'],0,',','.');
                $text = "Mismatch saldo stok dan lot\nBahan baku: " . (int)($material['mismatch_rows'] ?? 0) . ' profil (' . number_format((float)($material['absolute_gap'] ?? 0), 2, ',', '.') . ' qty)\nComponent: ' . (int)($component['mismatch_rows'] ?? 0) . ' profil (' . number_format((float)($component['absolute_gap'] ?? 0), 2, ',', '.') . ' qty)\n\nRincian prioritas:\n'.implode("\n",$details).($mismatchCount>count($details)?"\n... dan ".($mismatchCount-count($details))." profil lainnya":"")."\nPeriksa rekonsiliasi sebelum melakukan repair.\n" . $url;
                $queued += $this->enqueue_report($channel, 'INVENTORY_MISMATCH', $dateId, $revisionFor('INVENTORY_MISMATCH'), $text);
            }
        }

        if (isset($due['STOCK_ADJUSTMENT_POSTED'])) {
            $adjustmentLines=[]; $docCount=0;
            if($this->db->table_exists('inv_stock_adjustment')){
                $docCount+=(int)($this->db->query("SELECT COUNT(*) n FROM inv_stock_adjustment WHERE status='POSTED' AND DATE(posted_at)=?",[$date])->row_array()['n']??0);
                $headers=$this->db->query("SELECT a.id,a.adjustment_no,a.stock_scope,a.destination_type,a.notes,a.posted_at,d.name division_name,u.username actor_name FROM inv_stock_adjustment a LEFT JOIN mst_operational_division d ON d.id=a.division_id LEFT JOIN auth_user u ON u.id=a.posted_by WHERE a.status='POSTED' AND DATE(a.posted_at)=? ORDER BY a.posted_at DESC,a.id DESC LIMIT 10",[$date])->result_array();
                foreach($headers as $header){
                    $place=trim((string)$header['stock_scope'].' / '.(string)($header['division_name']??'').' / '.(string)$header['destination_type'],' /');
                    $adjustmentLines[]='ADJ '.$header['adjustment_no'].' | '.$place.' | '.date('H:i',strtotime((string)$header['posted_at'])).(!empty($header['actor_name'])?' | oleh '.$header['actor_name']:'');
                    if(!empty($header['notes'])) $adjustmentLines[]='  Catatan: '.$header['notes'];
                    $lines=$this->db->query("SELECT l.*,COALESCE(i.item_name,m.material_name,l.profile_name,'Barang') item_name FROM inv_stock_adjustment_line l LEFT JOIN mst_item i ON i.id=l.item_id LEFT JOIN mst_material m ON m.id=l.material_id WHERE l.adjustment_id=? ORDER BY l.line_no LIMIT 6",[(int)$header['id']])->result_array();
                    foreach($lines as $line){
                        $unit=(string)($line['profile_content_uom_code']??''); $change=[];
                        foreach([['qty_adjustment_plus_content','Penambahan','adjustment_plus_reason_code'],['qty_variance_content','Selisih/koreksi','variance_reason_code'],['qty_waste_content','Waste','waste_reason_code'],['qty_spoil_content','Spoilage','spoil_reason_code'],['qty_process_loss_content','Process loss','process_loss_reason_code']] as [$qtyColumn,$label,$reasonColumn]){
                            $qty=(float)($line[$qtyColumn]??0); if(abs($qty)<0.0001) continue;
                            $reason=trim((string)($line[$reasonColumn]??''));
                            $change[]=$label.' '.number_format($qty,2,',','.').' '.$unit.($reason!==''?' ('.str_replace('_',' ',$reason).')':'');
                        }
                        if($line['system_qty_snapshot_content']!==null && $line['physical_qty_snapshot_content']!==null) $change[]='Sistem '.number_format((float)$line['system_qty_snapshot_content'],2,',','.').' -> fisik '.number_format((float)$line['physical_qty_snapshot_content'],2,',','.').' '.$unit;
                        if((float)$line['deficit_settled_qty_content']>0) $change[]='Defisit tertutup '.number_format((float)$line['deficit_settled_qty_content'],2,',','.').' '.$unit;
                        $adjustmentLines[]='  - '.$line['item_name'].(!empty($line['profile_brand'])?' / '.$line['profile_brand']:'').': '.($change?implode('; ',$change):'baris tanpa perubahan qty');
                        if(!empty($line['note'])) $adjustmentLines[]='    Catatan: '.$line['note'];
                    }
                    if(count($lines)>=6) $adjustmentLines[]='  - Rincian baris dibatasi 6 item per dokumen.';
                }
            }
            if($this->db->table_exists('inv_component_adjustment') && $this->db->table_exists('inv_component_adjustment_line')){
                $docCount+=(int)($this->db->query("SELECT COUNT(*) n FROM inv_component_adjustment WHERE status='POSTED' AND DATE(posted_at)=?",[$date])->row_array()['n']??0);
                $headers=$this->db->query("SELECT a.id,a.adjustment_no,a.location_type,a.notes,a.posted_at,d.name division_name,e.employee_name actor_name FROM inv_component_adjustment a LEFT JOIN mst_operational_division d ON d.id=a.division_id LEFT JOIN org_employee e ON e.id=a.posted_by WHERE a.status='POSTED' AND DATE(a.posted_at)=? ORDER BY a.posted_at DESC,a.id DESC LIMIT 10",[$date])->result_array();
                foreach($headers as $header){
                    $place=trim((string)$header['location_type'].' / '.(string)($header['division_name']??''),' /');
                    $adjustmentLines[]='ADJ '.$header['adjustment_no'].' | Component | '.$place.' | '.date('H:i',strtotime((string)$header['posted_at'])).(!empty($header['actor_name'])?' | oleh '.$header['actor_name']:'');
                    if(!empty($header['notes'])) $adjustmentLines[]='  Catatan: '.$header['notes'];
                    $lines=$this->db->query("SELECT l.*,c.component_name,u.code uom_code FROM inv_component_adjustment_line l JOIN mst_component c ON c.id=l.component_id LEFT JOIN mst_uom u ON u.id=l.uom_id WHERE l.adjustment_id=? ORDER BY l.id LIMIT 6",[(int)$header['id']])->result_array();
                    foreach($lines as $line){
                        $unit=(string)($line['uom_code']??''); $change=[];
                        foreach([['qty_adjust_pos','Penambahan','adjustment_plus_reason_code'],['qty_adjust_neg','Koreksi minus','adjustment_minus_reason_code'],['qty_waste','Waste','waste_reason_code'],['qty_spoil','Spoilage','spoil_reason_code']] as [$qtyColumn,$label,$reasonColumn]){
                            $qty=(float)($line[$qtyColumn]??0); if(abs($qty)<0.0001) continue;
                            $reason=trim((string)($line[$reasonColumn]??''));
                            $change[]=$label.' '.number_format($qty,2,',','.').' '.$unit.($reason!==''?' ('.str_replace('_',' ',$reason).')':'');
                        }
                        if($line['system_qty_snapshot']!==null && $line['physical_qty_snapshot']!==null) $change[]='Sistem '.number_format((float)$line['system_qty_snapshot'],2,',','.').' -> fisik '.number_format((float)$line['physical_qty_snapshot'],2,',','.').' '.$unit;
                        if((float)$line['deficit_settled_qty']>0) $change[]='Defisit tertutup '.number_format((float)$line['deficit_settled_qty'],2,',','.').' '.$unit;
                        $adjustmentLines[]='  - '.$line['component_name'].': '.($change?implode('; ',$change):'baris tanpa perubahan qty').(!empty($line['note'])?' | '.$line['note']:'');
                    }
                    if(count($lines)>=6) $adjustmentLines[]='  - Rincian baris dibatasi 6 item per dokumen.';
                }
            }
            if ($docCount > 0) {
                $headerText="ADJUSTMENT STOK HARI INI | ".date('d-m-Y',strtotime($date))."\nDokumen: {$docCount}\n\n";
                $footer="\n\n".$this->notification_url('inventory/stock/adjustment'); $bodyLines=[]; $bytes=strlen($headerText)+strlen($footer); $omittedDetails=false;
                foreach($adjustmentLines as $line){if($bytes+strlen($line)+1>3500){$omittedDetails=true;break;}$bodyLines[]=$line;$bytes+=strlen($line)+1;}
                $text=$headerText.implode("\n",$bodyLines).($omittedDetails?"\n... rincian lain dibuka melalui link":"").$footer;
                $revision='today:'.$date.':'.substr(hash('sha256',$text),0,20);
                $queued += $this->enqueue_report($channel, 'STOCK_ADJUSTMENT_POSTED', $dateId, $revision, $text);
            }
        }

        if (isset($due['POS_AVAILABILITY_HEALTH']) && $this->db->table_exists('pos_product_availability_queue')) {
            $queue=$this->db->query("SELECT SUM(status='FAILED') AS failed, SUM(status IN ('QUEUED','PROCESSING') AND run_after < DATE_SUB(NOW(),INTERVAL 10 MINUTE)) AS overdue FROM pos_product_availability_queue")->row_array();
            $cache=['dirty'=>0,'stale'=>0];
            if ($this->db->table_exists('pos_product_availability_cache')) {
                $cache=$this->db->query("SELECT SUM(is_dirty=1) AS dirty, SUM(computed_at < DATE_SUB(NOW(),INTERVAL 30 MINUTE) AND availability_status IN ('OUT','LIMITED')) AS stale FROM pos_product_availability_cache")->row_array();
            }
            $probe=['mismatches'=>0];
            if ($this->db->table_exists('pos_product_availability_probe')) {
                $probe=$this->db->query("SELECT COUNT(*) AS mismatches FROM pos_product_availability_probe WHERE mismatch_flag=1 AND created_at >= DATE_SUB(NOW(),INTERVAL 24 HOUR)")->row_array();
            }
            $total=(int)($queue['failed']??0)+(int)($queue['overdue']??0)+(int)($cache['dirty']??0)+(int)($cache['stale']??0)+(int)($probe['mismatches']??0);
            if ($total>0) {
                $issues=[];
                $queueDetails=$this->db->query("SELECT q.id,q.status,q.attempts,q.last_error,p.product_name,o.outlet_name FROM pos_product_availability_queue q JOIN mst_product p ON p.id=q.product_id JOIN pos_outlet o ON o.id=q.outlet_id WHERE q.status='FAILED' OR (q.status IN ('QUEUED','PROCESSING') AND q.run_after<DATE_SUB(NOW(),INTERVAL 10 MINUTE)) ORDER BY (q.status='FAILED') DESC,q.updated_at LIMIT 6")->result_array();
                foreach($queueDetails as $item) $issues[]='- Queue #'.$item['id'].' '.$item['status'].' | '.$item['product_name'].' @ '.$item['outlet_name'].(!empty($item['last_error'])?' | '.mb_substr((string)$item['last_error'],0,100):'');
                if($this->db->table_exists('pos_product_availability_probe')){
                    $probeDetails=$this->db->query("SELECT p.product_name,o.outlet_name,x.cache_status,x.cache_qty,x.live_status,x.live_qty FROM pos_product_availability_probe x JOIN mst_product p ON p.id=x.product_id JOIN pos_outlet o ON o.id=x.outlet_id WHERE x.mismatch_flag=1 AND x.created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR) ORDER BY x.created_at DESC LIMIT 5")->result_array();
                    foreach($probeDetails as $item) $issues[]='- Mismatch '.$item['product_name'].' @ '.$item['outlet_name'].' | cache '.$item['cache_status'].' '.number_format((float)$item['cache_qty'],2,',','.').' vs live '.$item['live_status'].' '.number_format((float)$item['live_qty'],2,',','.');
                }
                if($this->db->table_exists('pos_product_availability_cache')){
                    $cacheDetails=$this->db->query("SELECT p.product_name,o.outlet_name,c.availability_status,c.is_dirty,c.computed_at FROM pos_product_availability_cache c JOIN mst_product p ON p.id=c.product_id JOIN pos_outlet o ON o.id=c.outlet_id WHERE c.is_dirty=1 OR (c.computed_at<DATE_SUB(NOW(),INTERVAL 30 MINUTE) AND c.availability_status IN ('OUT','LIMITED')) ORDER BY c.is_dirty DESC,c.computed_at LIMIT 5")->result_array();
                    foreach($cacheDetails as $item) $issues[]='- Cache '.$item['product_name'].' @ '.$item['outlet_name'].' | '.($item['is_dirty']?'DIRTY':'lama').' | '.$item['availability_status'];
                }
                $text="Health ketersediaan POS perlu diperiksa\nQueue gagal: ".(int)($queue['failed']??0)." | antrean >10 menit: ".(int)($queue['overdue']??0)."\nCache dirty: ".(int)($cache['dirty']??0)." | cache OUT/LIMITED >30 menit: ".(int)($cache['stale']??0)." | mismatch probe 24 jam: ".(int)($probe['mismatches']??0)."\n".($issues?"\nRincian:\n".implode("\n",$issues)."\n":'').$this->notification_url('pos/availability-queue');
                $queued += $this->enqueue_report($channel,'POS_AVAILABILITY_HEALTH',$dateId,$revisionFor('POS_AVAILABILITY_HEALTH'),$text);
            }
        }

        if (isset($due['POS_STOCK_COMMIT_HEALTH'])) {
            $failedJobs=$this->db->table_exists('pos_runtime_job') ? $this->db->query("SELECT COUNT(*) AS n FROM pos_runtime_job WHERE status='FAILED' AND created_at >= DATE_SUB(NOW(),INTERVAL 24 HOUR)")->row_array() : ['n'=>0];
            $stuckJobs=$this->db->table_exists('pos_runtime_job') ? $this->db->query("SELECT COUNT(*) AS n FROM pos_runtime_job WHERE status IN ('QUEUED','PROCESSING') AND run_after < DATE_SUB(NOW(),INTERVAL 10 MINUTE)")->row_array() : ['n'=>0];
            $failedCommits=$this->db->table_exists('pos_stock_commit') ? $this->db->query("SELECT COUNT(*) AS n FROM pos_stock_commit WHERE commit_status='FAILED' AND created_at >= DATE_SUB(NOW(),INTERVAL 24 HOUR)")->row_array() : ['n'=>0];
            $total=(int)($failedJobs['n']??0)+(int)($stuckJobs['n']??0)+(int)($failedCommits['n']??0);
            if ($total>0) {
                $issues=[];
                if($this->db->table_exists('pos_runtime_job')){
                    $jobDetails=$this->db->query("SELECT j.job_code,j.status,j.order_id,o.order_no,j.last_error FROM pos_runtime_job j LEFT JOIN pos_order o ON o.id=j.order_id WHERE (j.status='FAILED' AND j.created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR)) OR (j.status IN ('QUEUED','PROCESSING') AND j.run_after<DATE_SUB(NOW(),INTERVAL 10 MINUTE)) ORDER BY (j.status='FAILED') DESC,j.updated_at LIMIT 10")->result_array();
                    foreach($jobDetails as $item) $issues[]='- Job '.$item['job_code'].' | order '.($item['order_no']?:('#'.$item['order_id'])).' | '.$item['status'].(!empty($item['last_error'])?' | '.mb_substr((string)$item['last_error'],0,100):'');
                }
                if($this->db->table_exists('pos_stock_commit')){
                    $commitDetails=$this->db->query("SELECT c.commit_no,c.commit_status,o.order_no,p.outlet_name,c.notes FROM pos_stock_commit c LEFT JOIN pos_order o ON o.id=c.order_id LEFT JOIN pos_outlet p ON p.id=c.outlet_id WHERE c.commit_status='FAILED' AND c.created_at>=DATE_SUB(NOW(),INTERVAL 24 HOUR) ORDER BY c.created_at DESC LIMIT 8")->result_array();
                    foreach($commitDetails as $item) $issues[]='- Snapshot '.$item['commit_no'].' | order '.($item['order_no']?:'-').' | '.($item['outlet_name']?:'-').(!empty($item['notes'])?' | '.$item['notes']:'');
                }
                $text="Proses stock commit POS bermasalah\nJob gagal 24 jam: ".(int)($failedJobs['n']??0)." | job tertahan >10 menit: ".(int)($stuckJobs['n']??0)." | snapshot gagal 24 jam: ".(int)($failedCommits['n']??0).($issues?"\n\nRincian:\n".implode("\n",$issues):'')."\n".$this->notification_url('pos/stock-commit-audit');
                $queued += $this->enqueue_report($channel,'POS_STOCK_COMMIT_HEALTH',$dateId,$revisionFor('POS_STOCK_COMMIT_HEALTH'),$text);
            }
        }

        if (isset($due['INVENTORY_NEGATIVE_STOCK'])) {
            $month=date('Y-m-01',strtotime($date)); $material=0; $component=0;
            if ($this->db->table_exists('inv_division_monthly_stock')) $material=(int)($this->db->query('SELECT COUNT(*) AS n FROM inv_division_monthly_stock WHERE month_key=? AND closing_qty_content < -0.0001',[$month])->row_array()['n']??0);
            if ($this->db->table_exists('inv_component_monthly_stock')) $component=(int)($this->db->query('SELECT COUNT(*) AS n FROM inv_component_monthly_stock WHERE month_key=? AND closing_qty < -0.0001',[$month])->row_array()['n']??0);
            if ($material+$component>0) {
                $negative=[];
                if($material>0){$rows=$this->db->query("SELECT COALESCE(i.item_name,m.material_name,s.profile_name,'Material') item_name,COALESCE(od.name,'-') division_name,s.destination_type,s.closing_qty_content qty,COALESCE(u.code,'') uom_code,s.total_value FROM inv_division_monthly_stock s LEFT JOIN mst_item i ON i.id=s.item_id LEFT JOIN mst_material m ON m.id=s.material_id LEFT JOIN mst_operational_division od ON od.id=s.division_id LEFT JOIN mst_uom u ON u.id=s.content_uom_id WHERE s.month_key=? AND s.closing_qty_content < -0.0001 ORDER BY s.closing_qty_content LIMIT 8",[$month])->result_array();foreach($rows as $r)$negative[]='- Bahan baku: '.$r['item_name'].' | '.$r['division_name'].' / '.$r['destination_type'].' | '.number_format((float)$r['qty'],2,',','.').' '.$r['uom_code'].' | Rp '.number_format((float)$r['total_value'],0,',','.');}
                if($component>0){$rows=$this->db->query("SELECT c.component_name item_name,COALESCE(od.name,'-') division_name,s.location_type,s.closing_qty qty,COALESCE(u.code,'') uom_code,s.total_value FROM inv_component_monthly_stock s JOIN mst_component c ON c.id=s.component_id LEFT JOIN mst_operational_division od ON od.id=s.division_id LEFT JOIN mst_uom u ON u.id=s.uom_id WHERE s.month_key=? AND s.closing_qty < -0.0001 ORDER BY s.closing_qty LIMIT 8",[$month])->result_array();foreach($rows as $r)$negative[]='- Component: '.$r['item_name'].' | '.$r['division_name'].' / '.$r['location_type'].' | '.number_format((float)$r['qty'],2,',','.').' '.$r['uom_code'].' | Rp '.number_format((float)$r['total_value'],0,',','.');}
                $text="Saldo stok negatif ditemukan\nBahan baku: {$material} profil | Component: {$component} profil\nRincian:\n".implode("\n",$negative)."\nPeriksa matrix dan rekonsiliasi stok.\n".$this->notification_url('inventory/stock/health');
                $queued += $this->enqueue_report($channel,'INVENTORY_NEGATIVE_STOCK',$dateId,$revisionFor('INVENTORY_NEGATIVE_STOCK'),$text);
            }
        }

        foreach (['INVENTORY_USAGE_SPIKE'=>'out_total_value','INVENTORY_WASTE_SPIKE'=>'waste_total_value'] as $event=>$primaryColumn) {
            if (!isset($due[$event])) continue;
            $month=date('Y-m-01',strtotime($date)); $elapsed=max(1,(int)date('j',strtotime($date))); $parts=[];
            $tables=[
                ['inv_division_monthly_stock',$primaryColumn==='out_total_value'?'out_total_value':'(waste_total_value+spoilage_total_value+process_loss_total_value)','Bahan baku'],
                ['inv_component_monthly_stock',$primaryColumn==='out_total_value'?'out_total_value':'(waste_total_value+spoil_total_value)','Component'],
            ];
            foreach($tables as [$table,$valueExpr,$label]) {
                if(!$this->db->table_exists($table)) continue;
                $current=(float)($this->db->query("SELECT COALESCE(SUM({$valueExpr}),0) AS value_total FROM {$table} WHERE month_key=?",[$month])->row_array()['value_total']??0);
                $history=$this->db->query("SELECT month_key, SUM({$valueExpr}) AS value_total FROM {$table} WHERE month_key >= DATE_SUB(?,INTERVAL 3 MONTH) AND month_key < ? GROUP BY month_key",[$month,$month])->result_array();
                $daily=[]; foreach($history as $h){$days=(int)date('t',strtotime((string)$h['month_key']));$daily[]=(float)$h['value_total']/max(1,$days);}
                $baseline=$daily?array_sum($daily)/count($daily):0; $expected=$baseline*$elapsed;
                if($current>=100000 && $expected>0 && $current>$expected*1.5) $parts[]=$label.' Rp '.number_format($current,0,',','.').' (baseline prorata Rp '.number_format($expected,0,',','.').')';
            }
            if($parts){$title=$event==='INVENTORY_USAGE_SPIKE'?'Nilai pemakaian / HPP':'Nilai waste / spoilage / process loss';$url=$event==='INVENTORY_USAGE_SPIKE'?'pos/reports/cost-control':'inventory/stock/health';$text=$title." bulan ini melonjak\n".implode("\n",$parts)."\n".$this->notification_url($url);$queued+=$this->enqueue_report($channel,$event,$dateId,$revisionFor($event),$text);}
        }

        if (isset($due['INVENTORY_UNMATCHED_CONSUMPTION']) && $this->db->table_exists('pos_stock_commit_line') && $this->db->table_exists('pos_stock_commit')) {
            $row=$this->db->query("SELECT COUNT(*) AS n FROM pos_stock_commit_line l JOIN pos_stock_commit c ON c.id=l.commit_id WHERE c.committed_at >= DATE_SUB(NOW(),INTERVAL 24 HOUR) AND c.commit_status IN ('COMMITTED','PARTIAL_REVERSED') AND l.committed_qty > 0.0001 AND (l.movement_ref_type='NONE' OR l.movement_ref_type IS NULL)")->row_array();
            if((int)($row['n']??0)>0){$rows=$this->db->query("SELECT c.commit_no,o.order_no,p.outlet_name,l.source_name_snapshot,l.source_kind,l.resolved_source_division_name,l.committed_qty,l.required_uom_id,l.movement_ref_type FROM pos_stock_commit_line l JOIN pos_stock_commit c ON c.id=l.commit_id LEFT JOIN pos_order o ON o.id=c.order_id LEFT JOIN pos_outlet p ON p.id=c.outlet_id WHERE c.committed_at >= DATE_SUB(NOW(),INTERVAL 24 HOUR) AND c.commit_status IN ('COMMITTED','PARTIAL_REVERSED') AND l.committed_qty > 0.0001 AND (l.movement_ref_type='NONE' OR l.movement_ref_type IS NULL) ORDER BY c.committed_at DESC,l.id LIMIT 10")->result_array();$lines=[];foreach($rows as $r)$lines[]='- '.($r['order_no']?:$r['commit_no']).' | '.$r['outlet_name'].' | '.($r['source_name_snapshot']?:'Sumber tidak diketahui').' ('.$r['source_kind'].')'.(!empty($r['resolved_source_division_name'])?' / '.$r['resolved_source_division_name']:'').' | qty '.number_format((float)$r['committed_qty'],2,',','.');$text="Konsumsi POS tanpa referensi issue stok\n".(int)$row['n']." baris commit 24 jam terakhir belum terhubung ke issue/ledger.\nRincian terbaru:\n".implode("\n",$lines).((int)$row['n']>count($lines)?"\n... dan ".((int)$row['n']-count($lines)).' baris lainnya':'')."\nPeriksa recipe, component, dan stock commit.\n".$this->notification_url('pos/stock-commit-audit');$queued+=$this->enqueue_report($channel,'INVENTORY_UNMATCHED_CONSUMPTION',$dateId,$revisionFor('INVENTORY_UNMATCHED_CONSUMPTION'),$text);}
        }

        if (isset($due['INVENTORY_OPNAME_PENDING']) && $this->db->table_exists('inv_stock_period')) {
            $currentMonth=date('Y-m-01',strtotime($date));
            $previous=date('Y-m-01',strtotime($currentMonth.' -1 month'));
            $row=$this->db->query("SELECT COUNT(*) AS n, GROUP_CONCAT(CONCAT(stock_domain,': ',status) ORDER BY stock_domain SEPARATOR ', ') AS details FROM inv_stock_period WHERE period_month=? AND status<>'CLOSED'",[$previous])->row_array();
            if((int)($row['n']??0)>0){$text="Periode opname / rekonsiliasi bulan sebelumnya belum ditutup\n".(string)($row['details']??'')."\nTinjau periode stok sebelum tutup buku.\n".$this->notification_url('inventory/stock/periods');$queued+=$this->enqueue_report($channel,'INVENTORY_OPNAME_PENDING',$dateId,$revisionFor('INVENTORY_OPNAME_PENDING'),$text);}
        }

        if (isset($due['PROCUREMENT_PENDING'])) {
            $division=$this->db->table_exists('pur_division_request') ? (int)($this->db->query("SELECT COUNT(*) AS n FROM pur_division_request WHERE status='SUBMITTED' AND created_at < DATE_SUB(NOW(),INTERVAL 2 HOUR)")->row_array()['n']??0) : 0;
            $store=$this->db->table_exists('pur_store_request') ? (int)($this->db->query("SELECT COUNT(*) AS n FROM pur_store_request WHERE status='SUBMITTED' AND created_at < DATE_SUB(NOW(),INTERVAL 2 HOUR)")->row_array()['n']??0) : 0;
            if($division+$store>0){$lines=[];if($division){$rows=$this->db->query("SELECT r.request_no,r.created_at,d.name division_name,r.destination_type FROM pur_division_request r LEFT JOIN mst_operational_division d ON d.id=r.division_id WHERE r.status='SUBMITTED' AND r.created_at<DATE_SUB(NOW(),INTERVAL 2 HOUR) ORDER BY r.created_at LIMIT 8")->result_array();foreach($rows as $r)$lines[]='- Pengajuan '.$r['request_no'].' | '.($r['division_name']??'-').' / '.$r['destination_type'].' | '.date('d-m H:i',strtotime((string)$r['created_at']));}if($store){$rows=$this->db->query("SELECT sr.sr_no,sr.created_at,d.name division_name,sr.destination_type FROM pur_store_request sr LEFT JOIN mst_operational_division d ON d.id=sr.request_division_id WHERE sr.status='SUBMITTED' AND sr.created_at<DATE_SUB(NOW(),INTERVAL 2 HOUR) ORDER BY sr.created_at LIMIT 8")->result_array();foreach($rows as $r)$lines[]='- Store request '.$r['sr_no'].' | '.($r['division_name']??'-').' / '.$r['destination_type'].' | '.date('d-m H:i',strtotime((string)$r['created_at']));}$text="Pengajuan pengadaan tertunda lebih dari 2 jam\nPO/SR divisi: {$division} | Store request: {$store}\nRincian:\n".implode("\n",$lines)."\n".$this->notification_url('procurement/division-po-sr');$queued+=$this->enqueue_report($channel,'PROCUREMENT_PENDING',$dateId,$revisionFor('PROCUREMENT_PENDING'),$text);}
        }

        if (isset($due['POS_CASHIER_SESSION_HEALTH']) && $this->db->table_exists('pos_cashier_session')) {
            $row=$this->db->query("SELECT COUNT(*) AS n FROM pos_cashier_session WHERE session_status='OPEN' AND login_at < DATE_SUB(NOW(),INTERVAL 16 HOUR)")->row_array();
            if((int)($row['n']??0)>0){$text="Sesi kasir masih terbuka lebih dari 16 jam\n".(int)$row['n']." sesi perlu diperiksa. Jangan tutup otomatis sebelum memastikan transaksi dan shift.\n".$this->notification_url('pos/cashier');$queued+=$this->enqueue_report($channel,'POS_CASHIER_SESSION_HEALTH',$dateId,$revisionFor('POS_CASHIER_SESSION_HEALTH'),$text);}
        }

        if (isset($due['FINANCE_PAYABLE_DUE']) && $this->db->table_exists('fin_payable')) {
            $row=$this->db->query("SELECT COUNT(*) AS n, COALESCE(SUM(outstanding_amount),0) AS amount, SUM(due_date < CURDATE()) AS overdue FROM fin_payable WHERE status IN ('OPEN','PARTIAL') AND outstanding_amount > 0.01 AND due_date <= DATE_ADD(CURDATE(),INTERVAL 7 DAY)")->row_array();
            if((int)($row['n']??0)>0){$text="Hutang jatuh tempo / terlambat dalam 7 hari\nDokumen: ".(int)$row['n']." | terlambat: ".(int)($row['overdue']??0)." | sisa Rp ".number_format((float)$row['amount'],0,',','.')."\nPeriksa daftar hutang dan jadwalkan pembayaran.\n".$this->notification_url('finance/utang');$queued+=$this->enqueue_report($channel,'FINANCE_PAYABLE_DUE',$dateId,$revisionFor('FINANCE_PAYABLE_DUE'),$text);}
        }

        if (isset($due['CASH_RECONCILIATION_ALERT']) && $this->db->table_exists('fin_cash_reconciliation') && $this->db->table_exists('fin_cash_reconciliation_line')) {
            $row=$this->db->query("SELECT COUNT(DISTINCT r.id) AS n, COUNT(l.id) AS lines, COALESCE(SUM(ABS(l.difference_amount)),0) AS gap FROM fin_cash_reconciliation r JOIN fin_cash_reconciliation_line l ON l.reconciliation_id=r.id WHERE r.status<>'COMPLETED' AND r.created_at < DATE_SUB(NOW(),INTERVAL 1 DAY) AND (l.status IN ('OPEN','UNCHECKED') OR ABS(l.difference_amount)>0.01)")->row_array();
            if((int)($row['n']??0)>0){$text="Rekonsiliasi rekening belum selesai dan masih memiliki selisih\nPutaran: ".(int)$row['n']." | baris: ".(int)($row['lines']??0)." | total selisih absolut Rp ".number_format((float)$row['gap'],0,',','.')."\n".$this->notification_url('finance-reports/cash-reconciliation');$queued+=$this->enqueue_report($channel,'CASH_RECONCILIATION_ALERT',$dateId,$revisionFor('CASH_RECONCILIATION_ALERT'),$text);}
        }
        foreach (array_keys($due) as $event) $this->db->where('channel',$channel)->where('event_code',$event)->update('app_notification_rule',['last_report_scan_at'=>date('Y-m-d H:i:s')]);
        return $queued;
    }

    private function report_attendance(string $channel, DateTimeImmutable $now): int
    {
        foreach (['att_shift_schedule','att_shift','att_daily','org_employee'] as $table) if (!$this->db->table_exists($table)) return 0;
        $notificationRules=$this->rules($channel);
        $date = $now->format('Y-m-d');
        $monthStart = $now->modify('first day of this month')->format('Y-m-d');
        $checkinInterval=max(5,(int)($notificationRules['ATTENDANCE_MISSING_CHECKIN']['interval_minutes'] ?? 30))*60;
        $checkoutInterval=max(5,(int)($notificationRules['ATTENDANCE_MISSING_CHECKOUT']['interval_minutes'] ?? 30))*60;
        $rows = $this->db->query("SELECT ss.employee_id, ss.schedule_date, ss.shift_id, s.shift_name, s.start_time, s.end_time, s.is_overnight, s.grace_late_minute, e.employee_name, e.division_id, d.division_name, ad.checkin_at, ad.checkout_at FROM att_shift_schedule ss JOIN att_shift s ON s.id=ss.shift_id JOIN org_employee e ON e.id=ss.employee_id AND e.is_active=1 LEFT JOIN org_division d ON d.id=e.division_id LEFT JOIN att_daily ad ON ad.employee_id=ss.employee_id AND ad.attendance_date=ss.schedule_date WHERE ss.schedule_date BETWEEN ? AND ? AND (ad.checkin_at IS NULL OR ad.checkout_at IS NULL) ORDER BY ss.schedule_date, s.start_time, e.employee_name", [$monthStart, $date])->result_array();
        $missingIn = $missingOut = $historyIn = $historyOut = [];
        foreach ($rows as $row) {
            $shiftDate = new DateTimeImmutable($row['schedule_date'] . ' ' . $row['start_time'], $now->getTimezone());
            $endDate = new DateTimeImmutable($row['schedule_date'] . ' ' . $row['end_time'], $now->getTimezone());
            if ((int)$row['is_overnight'] === 1 || $endDate <= $shiftDate) $endDate = $endDate->modify('+1 day');
            $deadline = $shiftDate->modify('+' . max(0, (int)$row['grace_late_minute']) . ' minutes');
            $base = $row['schedule_date'] . '|shift:' . (int)$row['shift_id'] . '|division:' . (int)$row['division_id'];
            if (empty($row['checkin_at']) && $now >= $deadline) {
                if ($now <= $endDate) {
                    $bucket = max(0, (int)floor(($now->getTimestamp() - $deadline->getTimestamp()) / $checkinInterval));
                    $key = $base . '|bucket:' . $bucket;
                    $missingIn[$key]['date'] = $row['schedule_date'];
                    $missingIn[$key]['shift'] = $row['shift_name'];
                    $missingIn[$key]['division'] = $row['division_name'] ?: 'Tanpa divisi';
                    $missingIn[$key]['shift_id'] = (int)$row['shift_id'];
                    $missingIn[$key]['names'][] = $row['employee_name'];
                } elseif ($row['schedule_date'] === $date) {
                    $key = $base . '|final';
                    $missingIn[$key]['date'] = $row['schedule_date'];
                    $missingIn[$key]['shift'] = $row['shift_name'];
                    $missingIn[$key]['division'] = $row['division_name'] ?: 'Tanpa divisi';
                    $missingIn[$key]['shift_id'] = (int)$row['shift_id'];
                    $missingIn[$key]['final'] = true;
                    $missingIn[$key]['names'][] = $row['employee_name'];
                } else {
                    $key=$base;
                    $historyIn[$key]['date']=$row['schedule_date'];
                    $historyIn[$key]['shift']=$row['shift_name'];
                    $historyIn[$key]['division']=$row['division_name']?:'Tanpa divisi';
                    $historyIn[$key]['names'][]=$row['employee_name'];
                }
            }
            if (empty($row['checkout_at']) && $now >= $endDate) {
                if ($endDate->format('Y-m-d') === $date) {
                    $bucket=max(0,(int)floor(($now->getTimestamp()-$endDate->getTimestamp())/$checkoutInterval));
                    $key = $base . '|bucket:' . $bucket;
                    $missingOut[$key]['date'] = $row['schedule_date'];
                    $missingOut[$key]['shift'] = $row['shift_name'];
                    $missingOut[$key]['division'] = $row['division_name'] ?: 'Tanpa divisi';
                    $missingOut[$key]['shift_id'] = (int)$row['shift_id'];
                    $missingOut[$key]['names'][] = $row['employee_name'];
                } else {
                    $key=$base;
                    $historyOut[$key]['date']=$row['schedule_date'];
                    $historyOut[$key]['shift']=$row['shift_name'];
                    $historyOut[$key]['division']=$row['division_name']?:'Tanpa divisi';
                    $historyOut[$key]['names'][]=$row['employee_name'];
                }
            }
        }
        $queued = 0;
        foreach ($missingIn as $key => $group) {
            $names = array_slice(array_unique($group['names']), 0, 35);
            $reminder = !empty($group['final']) ? 'Shift hari ini sudah berakhir; absensi masuk masih belum tercatat.' : 'Diingatkan tiap ' . max(5,(int)($notificationRules['ATTENDANCE_MISSING_CHECKIN']['interval_minutes'] ?? 30)) . ' menit sampai jadwal pulang.';
            $text = "Belum absen masuk setelah batas toleransi\nTanggal: {$group['date']} | Shift: {$group['shift']} | Divisi: {$group['division']}\nPegawai: " . implode(', ', $names) . (count($group['names']) > 35 ? ' dan lainnya' : '') . "\n{$reminder}\n" . $this->notification_url('attendance/daily');
            $queued += $this->enqueue_report($channel, 'ATTENDANCE_MISSING_CHECKIN', $group['shift_id'], $key, $text);
        }
        foreach ($missingOut as $key => $group) {
            $text = "Belum absen pulang pada jadwal pulang\nTanggal: {$group['date']} | Shift: {$group['shift']} | Divisi: {$group['division']}\nPegawai: " . implode(', ', array_slice(array_unique($group['names']), 0, 35)) . (count($group['names']) > 35 ? ' dan lainnya' : '') . "\nDiingatkan tiap " . max(5,(int)($notificationRules['ATTENDANCE_MISSING_CHECKOUT']['interval_minutes'] ?? 30)) . " menit sampai tercatat.\n" . $this->notification_url('attendance/daily');
            $queued += $this->enqueue_report($channel, 'ATTENDANCE_MISSING_CHECKOUT', $group['shift_id'], $key, $text);
        }
        foreach ([
            'ATTENDANCE_MISSING_CHECKIN'=>$historyIn,
            'ATTENDANCE_MISSING_CHECKOUT'=>$historyOut,
        ] as $event=>$groups) {
            if(!$groups) continue;
            krsort($groups);
            $total=0; $detailLines=[];
            foreach($groups as $group){
                $names=array_values(array_unique($group['names'])); $total+=count($names);
                if(count($detailLines)<10){
                    $shown=array_slice($names,0,3);
                    $detailLines[]=$group['date'].' | '.$group['shift'].' / '.$group['division'].': '.implode(', ',$shown).(count($names)>3?' +'.(count($names)-3).' pegawai':'');
                }
            }
            $groupCount=count($groups); $hiddenGroups=max(0,$groupCount-count($detailLines));
            $headline=$event==='ATTENDANCE_MISSING_CHECKIN'?'Belum absen masuk bulan ini':'Belum absen pulang bulan ini';
            $body=$headline."\nBelum tercatat: {$total} pegawai aktif pada {$groupCount} jadwal sejak {$monthStart}.\nRincian:\n".implode("\n",$detailLines).($hiddenGroups>0?"\n... dan {$hiddenGroups} jadwal lainnya":"")."\nLengkapi/koreksi data melalui absensi harian.\n".$this->notification_url('attendance/daily');
            $revision='history:'.$date.':'.substr(hash('sha256',$body),0,24);
            $queued+=$this->enqueue_report($channel,$event,(int)$now->format('Ymd'),$revision,$body);
        }
        return $queued;
    }

    private function discover_reports(string $channel): int
    {
        $queued = 0;
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        foreach (['ATTENDANCE_MISSING_CHECKIN','ATTENDANCE_MISSING_CHECKOUT'] as $event) {
            if (!empty($this->rules($channel)[$event]['is_enabled']) && $this->allowed($event)) {
                $queued += $this->report_attendance($channel, $now);
                break;
            }
        }
        $rules = $this->rules($channel);
        $event='ATTENDANCE_PENDING_REQUEST';
        $rule=$rules[$event] ?? [];
        $last=strtotime((string)($rule['last_report_scan_at'] ?? '')) ?: 0;
        $mode=$rule['delivery_mode'] ?? 'PERIODIC';
        $interval=$mode==='REALTIME' ? 1 : max(5,(int)($rule['interval_minutes'] ?? 60));
        if (!empty($rule['is_enabled']) && $this->allowed($event) && ($mode==='REALTIME' || time()-$last >= $interval*60) && $this->db->table_exists('att_pending_request')) {
            $monthStart=$now->format('Y-m-01'); $monthEnd=$now->format('Y-m-t');
            $pending=$this->db->query("SELECT COUNT(*) AS total,COALESCE(MAX(id),0) AS last_id FROM att_pending_request WHERE status='PENDING' AND request_date BETWEEN ? AND ?",[$monthStart,$monthEnd])->row_array();
            if ((int)($pending['total'] ?? 0)>0) {
                $stamp=$mode==='REALTIME' ? $now->format('Y-m-d').'|state:'.(int)$pending['total'].'|last:'.(int)$pending['last_id'] : $now->format('Y-m-d H:i');
                $message="Pengajuan absensi menunggu verifikasi\n".(int)$pending['total']." pengajuan masih PENDING. Buka menu pengajuan absensi untuk memeriksa detail.\n".$this->notification_url('attendance/pending-requests');
                $queued+=$this->enqueue_report($channel,$event,(int)$now->format('Ymd'),$stamp,$message);
            } else {
                // Do not deliver an old queued reminder after its requests leave the visible month/status.
                $this->db->where('channel',$channel)->where('event_code',$event)->where('status','PENDING')
                    ->update('app_notification_queue',['status'=>'CANCELLED','last_error'=>'Dibatalkan: tidak ada pengajuan absensi pending pada bulan berjalan.']);
            }
            $this->db->where('channel',$channel)->where('event_code',$event)->update('app_notification_rule',['last_report_scan_at'=>$now->format('Y-m-d H:i:s')]);
        }
        $queued+=$this->report_inventory($channel,$now->format('Y-m-d'));
        return $queued;
    }

    /** Existing CLI channel workers call this; no HTTP dispatch, no new cron required if they already run. */
    public function run(string $channel, callable $send): array
    {
        if (!Module_notification::validChannel($channel) || !$this->ready() || !$this->allowed() || !$this->channel_enabled($channel)) return ['queued' => 0, 'processed' => 0, 'state' => 'DISABLED'];
        if (!$this->lock($channel)) return ['queued' => 0, 'processed' => 0, 'state' => 'BUSY'];
        $result = ['queued' => 0, 'processed' => 0, 'state' => 'OK'];
        try {
            $this->db->where('channel', $channel)->update('app_notification_rule', ['last_worker_at' => date('Y-m-d H:i:s')]);
            // The previous worker may have sent the message before dying. Retain evidence; do not retry blindly.
            $this->db->where('channel', $channel)->where('status', 'PROCESSING')->update('app_notification_queue', ['status' => 'UNKNOWN', 'last_error' => 'Proses sebelumnya terputus. Periksa tujuan sebelum mengirim ulang.']);
            $result['queued'] = $this->discover_orders($channel);
            $result['queued'] += $this->discover_reports($channel);
            $rows = $this->db->from('app_notification_queue')->where('channel', $channel)->where('status', 'PENDING')->group_start()->where('scheduled_at IS NULL',null,false)->or_where('scheduled_at <=',date('Y-m-d H:i:s'))->group_end()->order_by('id')->limit(10)->get()->result_array();
            $started = microtime(true);
            foreach ($rows as $row) {
                if (microtime(true) - $started > 40) break;
                $canonicalMessage=$this->canonicalize_message_urls((string)$row['message_text']);
                if($canonicalMessage!==(string)$row['message_text']){
                    $this->db->where('id',(int)$row['id'])->where('status','PENDING')->update('app_notification_queue',['message_text'=>$canonicalMessage]);
                    $row['message_text']=$canonicalMessage;
                }
                $rule = $this->rules($channel)[$row['event_code']] ?? [];
                $targets = $rule ? $this->live_targets($channel, $rule) : [];
                $valid = !empty($rule['is_enabled']) && $this->allowed($row['event_code'])
                    && isset($targets[$row['target_key']]) && $targets[$row['target_key']]['destination'] === $row['destination'];
                if ($valid && $row['event_code'] === 'DIVISION_REQUEST') {
                    $source = $this->db->select('status')->from('pur_division_request')->where('id', $row['source_id'])->get()->row_array();
                    $valid = $source && in_array($source['status'], ['SUBMITTED', 'VERIFIED'], true);
                } elseif ($valid && $row['event_code'] === 'DAILY_SALES') {
                    // A report is a snapshot, not a pos_order ID. Never apply the order cutoff to it.
                    require_once APPPATH . 'libraries/Daily_sales_pdf.php';
                    try {
                        Daily_sales_pdf::assertAttachment(['path' => $row['attachment_path'], 'name' => $row['attachment_name']]);
                        $valid = $channel === 'WA';
                    } catch (RuntimeException $error) {
                        $valid = false;
                    }
                } elseif ($valid && $this->report_event((string)$row['event_code'])) {
                    // Reports are immutable snapshots keyed by their own date/shift window, not POS order IDs.
                    $valid = (int)$row['source_id'] > 0;
                } elseif ($valid) {
                    $source = $this->db->select('status')->from('pos_order')->where('id', $row['source_id'])->get()->row_array();
                    $valid = (int)$row['source_id'] > (int)$rule['order_start_id'] && $source && !in_array($source['status'], ['VOID', 'CANCELLED', 'REJECTED', 'REFUND_FULL'], true);
                }
                if (!$valid || !$this->channel_enabled($channel)) {
                    $this->finish((int)$row['id'], 'CANCELLED', 'Kanal, modul, tujuan, atau dokumen sudah tidak aktif.');
                    continue;
                }
                $ok = $this->db->where('id', $row['id'])->where('status', 'PENDING')->update('app_notification_queue', ['status' => 'PROCESSING', 'attempts' => (int)$row['attempts'] + 1, 'claimed_at' => date('Y-m-d H:i:s')]);
                if (!$ok || $this->db->affected_rows() !== 1) continue;
                try {
                    $delivery = $send($row);
                    $status = !empty($delivery['ok']) ? 'SENT' : (($delivery['status'] ?? '') === 'FAILED' ? 'FAILED' : 'UNKNOWN');
                } catch (Throwable $error) {
                    $status = 'UNKNOWN';
                }
                $this->finish((int)$row['id'], $status, $status === 'SENT' ? null : ($status === 'UNKNOWN' ? 'Hasil pengiriman belum pasti. Periksa chat tujuan; tidak dicoba ulang otomatis.' : 'Pesan ditolak kanal. Periksa koneksi dan tujuan lalu coba kembali.'));
                $result['processed']++;
            }
        } finally {
            $this->unlock($channel);
        }
        return $result;
    }

    private function finish(int $id, string $status, ?string $error): void
    {
        $this->db->where('id', $id)->update('app_notification_queue', ['status' => $status, 'last_error' => $error, 'sent_at' => $status === 'SENT' ? date('Y-m-d H:i:s') : null]);
    }
}

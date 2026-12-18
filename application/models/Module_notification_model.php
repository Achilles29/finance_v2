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
            'app_notification_rule' => ['channel','event_code','is_enabled','order_start_id','targets_json','delivery_mode','interval_minutes','send_at_time','updated_by','updated_at','last_worker_at','last_report_scan_at'],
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
        if ($event==='UPSELL_PRIORITY') $features[]='INVENTORY_WAREHOUSE';
        if ($event==='SHRINKAGE_POSTED') $features[]='COMPONENT_PRODUCTION';
        if ($event !== '') $features[] = [
            'SELF_ORDER' => 'SELF_ORDER', 'ONLINE_ORDER' => 'ONLINE_ORDER', 'ROASTERY_ORDER' => 'ONLINE_ORDER',
            'WEB_ROASTERY_CART' => 'ONLINE_ORDER','WEB_ROASTERY_CHECKOUT' => 'ONLINE_ORDER',
            'WEB_MEMBER_CART' => 'ONLINE_ORDER','WEB_MEMBER_CHECKOUT' => 'ONLINE_ORDER',
            'POS_ORDER_INCOMING' => 'POS_WEB',
            'GRABFOOD_STOCK_MISMATCH' => 'ONLINE_ORDER',
            'DIVISION_REQUEST' => 'PROCUREMENT', 'DAILY_SALES' => 'SALES_REPORTING',
            'COMPONENT_PRODUCTION_TODAY' => 'COMPONENT_PRODUCTION',
            'UPSELL_PRIORITY' => 'SALES_REPORTING',
            'SHRINKAGE_POSTED' => 'INVENTORY_WAREHOUSE',
            'PROCUREMENT_PENDING' => 'PROCUREMENT', 'POS_CASHIER_SESSION_HEALTH' => 'POS_WEB',
            'FINANCE_PAYABLE_DUE' => 'FINANCE_ADVANCED', 'CASH_RECONCILIATION_ALERT' => 'FINANCE_ADVANCED',
            'ATTENDANCE_MISSING_CHECKIN' => 'ATTENDANCE', 'ATTENDANCE_MISSING_CHECKOUT' => 'ATTENDANCE',
            'ATTENDANCE_MISSING_CHECKOUT_MONTHLY' => 'ATTENDANCE',
            'ATTENDANCE_PENDING_REQUEST' => 'ATTENDANCE',
            'INVENTORY_MISMATCH' => 'INVENTORY_RECON', 'STOCK_DEFICIT_ACTIVE' => 'INVENTORY_RECON',
            'STOCKOUT_ACTIVE' => 'INVENTORY_WAREHOUSE', 'STAGNANT_STOCK' => 'INVENTORY_WAREHOUSE',
            'NEAR_EXPIRY' => 'INVENTORY_WAREHOUSE', 'STOCK_ADJUSTMENT_POSTED' => 'INVENTORY_RECON',
            'POS_AVAILABILITY_HEALTH' => 'POS_WEB', 'POS_STOCK_COMMIT_HEALTH' => 'POS_WEB',
            'INVENTORY_NEGATIVE_STOCK' => 'INVENTORY_RECON', 'INVENTORY_USAGE_SPIKE' => 'INVENTORY_RECON',
            'INVENTORY_WASTE_SPIKE' => 'INVENTORY_RECON', 'INVENTORY_UNMATCHED_CONSUMPTION' => 'POS_WEB',
            'PURCHASE_PRICE_SPIKE' => 'PROCUREMENT',
            'PURCHASE_SUGGESTION' => 'PROCUREMENT',
            'BONUS_TARGET_PROGRESS' => 'FINANCE_ADVANCED',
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
            $rules[$event] = ['is_enabled' => 0, 'order_start_id' => 0, 'targets' => [], 'delivery_mode'=>$mode,'interval_minutes'=>$minutes,'send_at_time'=>'20:00:00','title' => $title];
        }
        if (!$this->ready()) return $rules;
        foreach ($this->db->from('app_notification_rule')->where('channel', $channel)->get()->result_array() as $row) {
            $event = (string)$row['event_code'];
            if (!isset($rules[$event])) continue;
            $targets = json_decode((string)$row['targets_json'], true);
            $rules[$event] = array_merge($rules[$event], $row, ['targets' => is_array($targets) ? $targets : []]);
            if (empty($rules[$event]['send_at_time'])) $rules[$event]['send_at_time'] = '20:00:00';
            if ($event === 'PURCHASE_SUGGESTION' && $rules[$event]['delivery_mode'] === 'PERIODIC'
                && (int)$rules[$event]['interval_minutes'] === 1440) $rules[$event]['delivery_mode'] = 'SCHEDULED';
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
            $roasteryMax = $this->db->table_exists('shop_roastery_order') ? $this->db->query('SELECT COALESCE(MAX(id), 0) AS last_id FROM shop_roastery_order')->row_array() : ['last_id' => 0];
            foreach ($prepared as $event => $row) {
                // No retroactive broadcasts on enable or recipient change. A plain save preserves pending work.
                $changed = empty($old[$event]['is_enabled']) || $old[$event]['targets'] !== $row['targets'];
                $start = $row['enabled'] && $changed ? (int)($event === 'ROASTERY_ORDER' ? $roasteryMax['last_id'] : $max['last_id']) : (int)$old[$event]['order_start_id'];
                $isReport = $this->report_event($event) || $event === 'ATTENDANCE_PENDING_REQUEST';
                $resetScan = $isReport && $changed ? ',last_report_scan_at=NULL' : '';
                $ok = $this->db->query('INSERT INTO app_notification_rule (channel,event_code,is_enabled,order_start_id,targets_json,updated_by,updated_at) VALUES (?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled),order_start_id=VALUES(order_start_id),targets_json=VALUES(targets_json),updated_by=VALUES(updated_by),updated_at=NOW()' . $resetScan, [
                    $channel, $event, $row['enabled'] ? 1 : 0, $start,
                    json_encode($row['targets'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $actor ?: null,
                ]);
                if (!$ok) throw new RuntimeException('Pengaturan belum tersimpan. Coba kembali.');
                if ($event==='SHRINKAGE_POSTED') $this->set_shrinkage_activation($channel,$row['enabled'] && $changed);
                if (in_array($event,['WEB_ROASTERY_CART','WEB_ROASTERY_CHECKOUT','WEB_MEMBER_CART','WEB_MEMBER_CHECKOUT'],true) && $row['enabled'] && $changed) $this->set_web_activity_activation($channel,$event);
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
        if (in_array($event,['WEB_ROASTERY_CART','WEB_ROASTERY_CHECKOUT','WEB_MEMBER_CART','WEB_MEMBER_CHECKOUT'],true)) return ['REALTIME',5];
        if ($event === 'SHRINKAGE_POSTED') return ['REALTIME', 5];
        if (in_array($event, ['SELF_ORDER','ONLINE_ORDER','ROASTERY_ORDER','POS_ORDER_INCOMING','DIVISION_REQUEST','DAILY_SALES'], true)) return ['REALTIME', 15];
        if ($event === 'COMPONENT_PRODUCTION_TODAY') return ['REALTIME', 5];
        if ($event === 'ATTENDANCE_MISSING_CHECKOUT') return ['PERIODIC', 15];
        if ($event === 'ATTENDANCE_MISSING_CHECKIN') return ['PERIODIC', 30];
        if (in_array($event, ['ATTENDANCE_PENDING_REQUEST','GRABFOOD_STOCK_MISMATCH','STOCK_DEFICIT_ACTIVE','STOCKOUT_ACTIVE','STOCK_ADJUSTMENT_POSTED','POS_AVAILABILITY_HEALTH','POS_STOCK_COMMIT_HEALTH','INVENTORY_NEGATIVE_STOCK','INVENTORY_UNMATCHED_CONSUMPTION','PROCUREMENT_PENDING','POS_CASHIER_SESSION_HEALTH','FINANCE_PAYABLE_DUE','CASH_RECONCILIATION_ALERT','PURCHASE_PRICE_SPIKE'], true)) return ['PERIODIC', 60];
        if ($event === 'PURCHASE_SUGGESTION') return ['SCHEDULED', 1440];
        if ($event === 'BONUS_TARGET_PROGRESS') return ['SCHEDULED', 1440];
        if ($event === 'UPSELL_PRIORITY') return ['SCHEDULED', 1440];
        return ['PERIODIC', 1440];
    }

    public function save_center_settings(array $input, int $actor): void
    {
        if (!$this->ready() || !$this->allowed()) throw new RuntimeException('Skema atau lisensi notifikasi belum siap.');
        foreach (['WA','TELEGRAM'] as $channel) foreach (Module_notification::events($channel) as $event=>$title) {
            if (!isset($input[$channel][$event]['mode'])) throw new InvalidArgumentException('Formulir belum lengkap atau daftar notifikasi berubah. Muat ulang halaman; pengaturan lama tetap disimpan.');
        }
        $prepared=[];
        foreach (['WA','TELEGRAM'] as $channel) {
            $available=$this->available_targets($channel);
            foreach (Module_notification::events($channel) as $event=>$title) {
                $row=is_array($input[$channel][$event] ?? null)?$input[$channel][$event]:[];
                $mode=strtoupper(trim((string)($row['mode'] ?? 'REALTIME')));
                $minutes=(int)($row['interval'] ?? 15);
                if (!in_array($mode,['REALTIME','PERIODIC','SCHEDULED'],true) || !in_array($minutes,[5,10,15,30,60,120,240,1440],true)) throw new InvalidArgumentException($title . ': mode atau interval tidak valid.');
                $times = Module_notification::normalize_times($row['send_at_times'] ?? [trim((string)($row['send_at_time'] ?? '20:00'))]);
                if (count($times)>1 && !$this->db->field_exists('send_at_times_json','app_notification_rule')) throw new RuntimeException('Terapkan migrasi multi-jam notifikasi terlebih dahulu.');
                $sendAtTime = $times[0] . ':00';
                $targets=Module_notification::targets($row['targets'] ?? [], '', $available, $channel);
                $enabled=($row['enabled'] ?? '')==='1';
                if ($enabled && (!$targets || !$this->allowed($event))) throw new InvalidArgumentException($channel . ' · ' . $title . ': aktifkan hanya jika modul berlisensi dan tujuan valid sudah dipilih.');
                $prepared[$channel][$event]=['enabled'=>$enabled,'mode'=>$mode,'interval'=>$minutes,'send_at_time'=>$sendAtTime,'times'=>$times,'targets'=>$targets];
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
                $scheduleChanged=($old['delivery_mode']??'')!==$row['mode']
                    || (int)($old['interval_minutes']??0)!==$row['interval']
                    || Module_notification::rule_times($old)!==$row['times'];
                $orderStart=$row['enabled'] && $changed ? $max : (int)($old['order_start_id'] ?? 0);
                $resetScan=($this->report_event($event) || $event==='ATTENDANCE_PENDING_REQUEST') && ($changed||$scheduleChanged) ? ',last_report_scan_at=NULL' : '';
                $ok=$this->db->query('INSERT INTO app_notification_rule (channel,event_code,is_enabled,order_start_id,targets_json,delivery_mode,interval_minutes,send_at_time,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled),order_start_id=VALUES(order_start_id),targets_json=VALUES(targets_json),delivery_mode=VALUES(delivery_mode),interval_minutes=VALUES(interval_minutes),send_at_time=VALUES(send_at_time),updated_by=VALUES(updated_by),updated_at=NOW()' . $resetScan, [
                    $channel,$event,$row['enabled']?1:0,$orderStart,json_encode($row['targets'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$row['mode'],$row['interval'],$row['send_at_time'],$actor?:null,
                ]);
                if (!$ok) throw new RuntimeException('Pengaturan ' . $channel . ' gagal disimpan.');
                if ($event==='SHRINKAGE_POSTED') $this->set_shrinkage_activation($channel,$row['enabled'] && $changed);
                if (in_array($event,['WEB_ROASTERY_CART','WEB_ROASTERY_CHECKOUT','WEB_MEMBER_CART','WEB_MEMBER_CHECKOUT'],true) && $row['enabled'] && $changed) $this->set_web_activity_activation($channel,$event);
                if ($this->db->field_exists('send_at_times_json','app_notification_rule')) {
                    if (!$this->db->where('channel',$channel)->where('event_code',$event)->update('app_notification_rule',[
                        'send_at_times_json'=>json_encode($row['times'],JSON_THROW_ON_ERROR)
                    ])) throw new RuntimeException('Daftar jam kirim gagal disimpan.');
                }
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

    private function set_web_activity_activation(string $channel,string $event): void
    {
        if (!$this->db->query('UPDATE app_notification_rule SET event_start_at=NOW() WHERE channel=? AND event_code=?',[$channel,$event])) throw new RuntimeException('Batas awal notifikasi website gagal disimpan.');
    }

    private function discover_web_activity(string $channel): int
    {
        if (!$this->db->table_exists('web_traffic_shop_event')) return 0;
        $rules=$this->rules($channel);$queued=0;
        foreach (['WEB_ROASTERY_CART'=>'roastery_add','WEB_ROASTERY_CHECKOUT'=>'roastery_checkout','WEB_MEMBER_CART'=>'member_add','WEB_MEMBER_CHECKOUT'=>'member_checkout'] as $event=>$type) {
            $rule=$rules[$event]??[];
            if (empty($rule['is_enabled']) || empty($rule['event_start_at']) || !$this->allowed($event)) continue;
            foreach ($this->live_targets($channel,$rule) as $key=>$target) {
                $rows=$this->db->query("SELECT e.id,e.event_minute,e.hits FROM web_traffic_shop_event e WHERE e.event_code=? AND e.event_minute>=? AND e.event_minute<DATE_FORMAT(NOW(),'%Y-%m-%d %H:%i:00') AND e.event_minute>=DATE_SUB(NOW(),INTERVAL 1 DAY) AND NOT EXISTS (SELECT 1 FROM app_notification_queue q WHERE q.channel=? AND q.event_code=? AND q.source_id=e.id AND q.target_key=?) ORDER BY e.id LIMIT 30",[$type,$rule['event_start_at'],$channel,$event,$key])->result_array();
                foreach ($rows as $r) {
                    $isMember=strpos($type,'member_')===0;
                    $title=(substr($type,-4)==='_add'?'KERANJANG ':'CHECKOUT ').($isMember?'MEMBER':'ROASTERY');
                    $body=$title."\n".date('d-m-Y H:i',strtotime($r['event_minute']))." WIB\n".(int)$r['hits']." aktivitas pengunjung. Belum berarti pesanan dibayar.\n".$this->notification_url('landing-page/analytics?site='.($isMember?'member':'landing').'&tab=shop');
                    $queued+=$this->enqueue($channel,$event,(int)$r['id'],$key,$target,$body,0,'web-minute-v1');
                }
            }
        }
        return $queued;
    }

    private function set_shrinkage_activation(string $channel,bool $reset): void
    {
        if (!$reset) return;
        if (!$this->db->field_exists('event_start_at','app_notification_rule')) throw new RuntimeException('Terapkan migrasi notifikasi penyusutan terlebih dahulu.');
        if (!$this->db->query("UPDATE app_notification_rule SET event_start_at=NOW() WHERE channel=? AND event_code='SHRINKAGE_POSTED'",[$channel])) throw new RuntimeException('Batas awal notifikasi penyusutan belum tersimpan.');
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

    private function enqueue(string $channel, string $event, int $id, string $key, array $target, string $message, int $actor = 0, string $revision = '', array $attachment = [], bool $immediate = false): int
    {
        $rule=$this->rules($channel)[$event] ?? [];
        $scheduledAt=null;
        if (!$immediate && ($rule['delivery_mode'] ?? 'REALTIME')==='SCHEDULED') {
            $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta'));
            $scheduledAt=Module_notification::next_scheduled_at($rule,$now);
        } elseif (!$immediate && ($rule['delivery_mode'] ?? 'REALTIME')==='PERIODIC'
            && (!$this->report_event($event) || $event==='GRABFOOD_STOCK_MISMATCH')) {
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

    public function enqueue_test_now(string $channel, string $event, array $targetKeys, int $actor): int
    {
        if (!Module_notification::validChannel($channel) || !$this->ready() || !$this->channel_enabled($channel)) {
            throw new RuntimeException('Kanal notifikasi belum siap. Periksa pengaturan WA/Telegram dan migrasi.');
        }
        $events=Module_notification::events($channel);
        if (!isset($events[$event]) || !$this->allowed($event)) throw new RuntimeException('Jenis notifikasi tidak tersedia untuk kanal atau lisensi ini.');
        $available=$this->available_targets($channel);
        $targets=Module_notification::targets($targetKeys,'',$available,$channel);
        if (!$targets) throw new RuntimeException('Pilih setidaknya satu grup/tujuan aktif sebelum mengirim tes.');
        if (!$this->lock($channel)) throw new RuntimeException('Worker kanal sedang memproses pesan. Coba lagi sebentar.');
        try {
            $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta'));
            $example=[];
            if($event==='PURCHASE_PRICE_SPIKE'){
                $messages=$this->purchase_price_alert_messages($now->format('Y-m-d'));
                if(!$messages)throw new RuntimeException('Tidak ada kenaikan HPP/harga satuan hari ini untuk dites.');
            }elseif($event==='UPSELL_PRIORITY'){
                $ci =& get_instance();$ci->load->model('Upsell_model');
                $body=$ci->Upsell_model->notification_message();
                if ($body==='') throw new RuntimeException('Belum ada kandidat upsell dari stok divisi saat ini.');
                $messages=[$body."\n".$this->notification_url('pos/upsell')];
            }elseif($event==='SHRINKAGE_POSTED'){
                $ci =& get_instance();$ci->load->model('Shrinkage_report_model');
                $messages=[];
                foreach ($this->shrinkage_candidates('1970-01-01 00:00:00',20,true) as $candidate) {
                    $snapshot=$ci->Shrinkage_report_model->notification_snapshot($candidate['domain'],(int)$candidate['id']);
                    if ($snapshot) {$messages=[$this->shrinkage_message($snapshot)];break;}
                }
                if (!$messages) throw new RuntimeException('Belum ada dokumen penyusutan divisi POSTED yang bisa dipakai untuk tes.');
            }else{
                $example=$this->db->select('message_text,attachment_path,attachment_name')->from('app_notification_queue')
                    ->where('channel',$channel)->where('event_code',$event)
                    ->where_in('status',['SENT','PENDING','FAILED','UNKNOWN'])
                    ->not_like('message_text','[UJI NOTIFIKASI]','after')
                    ->order_by('created_at','DESC')->order_by('id','DESC')->limit(1)->get()->row_array();
                $operationalMessage=trim((string)($example['message_text']??''));
                if($operationalMessage===''){
                    throw new RuntimeException('Belum ada pesan operasional untuk jenis ini. Tes format baru tersedia setelah notifikasi asli pertama kali terbentuk.');
                }
                $messages=[$operationalMessage];
            }
            $sourceId=(int)$now->format('YmdHis');
            $attachment=[];
            if($event==='DAILY_SALES'){
                $attachment=['path'=>(string)($example['attachment_path']??''),'name'=>(string)($example['attachment_name']??'')];
                if($attachment['path']===''||$attachment['name']==='') throw new RuntimeException('Pesan Daily Sales terakhir tidak memiliki PDF yang dapat diuji.');
            }
            $queued=0;
            foreach($messages as $index=>$operationalMessage){
                $message="[UJI NOTIFIKASI]\nIsi di bawah memakai format notifikasi operasional.\n\n".$operationalMessage;
                foreach ($targets as $key=>$target) {
                    $revision='test:'.bin2hex(random_bytes(16)).':'.$index;
                    $queued += $this->enqueue($channel,$event,$sourceId,(string)$key,$target,$message,$actor,$revision,$attachment,true);
                }
            }
            return $queued;
        } finally {
            $this->unlock($channel);
        }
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
                if ($event === 'POS_ORDER_INCOMING' && $this->db->table_exists('shop_roastery_order') && $this->db->field_exists('pos_order_id', 'shop_roastery_order')) $statusFilter .= ' AND NOT EXISTS (SELECT 1 FROM shop_roastery_order ro WHERE ro.pos_order_id=o.id)';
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

    private function discover_roastery_orders(string $channel): int
    {
        if (!$this->db->table_exists('shop_roastery_order') || !$this->db->table_exists('shop_roastery_order_item')) return 0;
        $event = 'ROASTERY_ORDER';
        $rule = $this->rules($channel)[$event] ?? [];
        if (empty($rule['is_enabled']) || !$this->allowed($event)) return 0;
        $count = 0;
        foreach ($this->live_targets($channel, $rule) as $key => $target) {
            $orders = $this->db->query("SELECT o.id,o.order_no,o.total_amount,o.fulfillment,o.paid_at FROM shop_roastery_order o WHERE o.payment_status='PAID' AND o.id>? AND NOT EXISTS (SELECT 1 FROM app_notification_queue q WHERE q.channel=? AND q.event_code=? AND q.source_id=o.id AND q.target_key=?) ORDER BY o.id LIMIT 30", [(int)$rule['order_start_id'], $channel, $event, $key])->result_array();
            foreach ($orders as $order) {
                $id = (int)$order['id'];
                $items = $this->db->select('product_name, quantity')->where('order_id', $id)->order_by('id', 'ASC')->limit(10)->get('shop_roastery_order_item')->result_array();
                $message = "Pesanan Roastery dibayar\n" . Module_notification::clean((string)$order['order_no']) . "\n";
                foreach ($items as $item) $message .= '• ' . Module_notification::clean((string)$item['product_name']) . ' × ' . (int)$item['quantity'] . "\n";
                $message .= 'Total: Rp ' . number_format((float)$order['total_amount'], 0, ',', '.') . "\n" . ($order['fulfillment'] === 'DELIVERY' ? 'Pengiriman' : 'Ambil sendiri') . "\n" . $this->notification_url('pos/online-shop');
                $count += $this->enqueue($channel, $event, $id, $key, $target, $message);
            }
        }
        return $count;
    }

    private function shrinkage_source(int $sourceId): ?array
    {
        if ($sourceId<2) return null;
        $component=$sourceId%2===1;
        $table=$component?'inv_component_adjustment':'inv_stock_adjustment';
        $sql="SELECT status,posted_at FROM $table WHERE id=?".(!$component?" AND stock_scope='DIVISION'":'');
        return $this->db->query($sql,[intdiv($sourceId,2)])->row_array()?:null;
    }

    private function shrinkage_candidates(string $since,int $limit=10,bool $latest=false,?string $channel=null,?string $target=null): array
    {
        if (!$this->db->table_exists('inv_stock_adjustment') || !$this->db->table_exists('inv_component_adjustment')) return [];
        $sql="SELECT * FROM (
            SELECT h.id,h.id*2 source_id,'MATERIAL' domain,h.posted_at FROM inv_stock_adjustment h
            WHERE h.status='POSTED' AND h.stock_scope='DIVISION' AND h.division_id>0 AND h.posted_at>=?
            AND EXISTS (SELECT 1 FROM inv_stock_adjustment_line l WHERE l.adjustment_id=h.id
                AND (l.qty_spoil_content>0 OR l.qty_waste_content>0 OR l.qty_variance_content>0 OR l.qty_process_loss_content>0))
            UNION ALL SELECT h.id,h.id*2+1,'COMPONENT',h.posted_at FROM inv_component_adjustment h
            WHERE h.status='POSTED' AND h.division_id>0 AND h.posted_at>=?
            AND EXISTS (SELECT 1 FROM inv_component_adjustment_line l WHERE l.adjustment_id=h.id
                AND (l.qty_spoil>0 OR l.qty_waste>0 OR l.qty_adjust_neg>0))
        ) docs";
        $params=[$since,$since];
        if ($channel!==null && $target!==null) {
            $sql.=" WHERE NOT EXISTS (SELECT 1 FROM app_notification_queue q WHERE q.event_code='SHRINKAGE_POSTED' AND q.channel=? AND q.target_key=? AND q.source_id=docs.source_id AND q.message_text NOT LIKE '[UJI NOTIFIKASI]%')";
            array_push($params,$channel,$target);
        }
        $sql.=' ORDER BY posted_at '.($latest?'DESC':'ASC').',source_id '.($latest?'DESC':'ASC').' LIMIT '.max(1,min(30,$limit));
        return $this->db->query($sql,$params)->result_array();
    }

    private function shrinkage_message(array $snapshot): string
    {
        return Shrinkage_policy::notification_text($snapshot)."\n".$this->notification_url('inventory/shrinkage?'.http_build_query($snapshot['query']));
    }

    public function shrinkage_daily_messages(string $date): array
    {
        if (!$this->allowed('SHRINKAGE_POSTED')) return ['Laporan penyusutan tidak tersedia pada akses modul ini.'];
        $this->load->model('Shrinkage_report_model');
        $messages=[];
        foreach ($this->Shrinkage_report_model->daily_notification_snapshots($date) as $snapshot) {
            foreach (Shrinkage_policy::daily_messages($snapshot) as $message) {
                $messages[]=$message."\n".$this->notification_url('inventory/shrinkage?'.http_build_query($snapshot['query']));
            }
        }
        return $messages;
    }

    private function discover_shrinkage(string $channel): int
    {
        $event='SHRINKAGE_POSTED';$rule=$this->rules($channel)[$event]??[];
        if (empty($rule['is_enabled']) || empty($rule['event_start_at']) || !$this->allowed($event)) return 0;
        $targets=$this->live_targets($channel,$rule);
        if (!$targets) return 0;
        $ci =& get_instance();$ci->load->model('Shrinkage_report_model');
        $count=0;$snapshots=[];
        foreach ($targets as $key=>$target) {
            foreach ($this->shrinkage_candidates($rule['event_start_at'],10,false,$channel,$key) as $doc) {
                $sourceId=(int)$doc['source_id'];
                if (!array_key_exists($sourceId,$snapshots)) $snapshots[$sourceId]=$ci->Shrinkage_report_model->notification_snapshot($doc['domain'],(int)$doc['id']);
                $snapshot=$snapshots[$sourceId];
                $body=$snapshot?$this->shrinkage_message($snapshot):'Dilewati: tidak ada penyusutan neto pada ledger dokumen.';
                // Stable document key: later POS / purchase activity must not resend this event.
                $created=$this->enqueue($channel,$event,$sourceId,$key,$target,$body,0,'posted-v1');
                if ($snapshot) $count+=$created;
                else $this->db->where('delivery_key',Module_notification::key($channel,$event,$sourceId,$key,'posted-v1'))
                    ->where('status','PENDING')->update('app_notification_queue',['status'=>'CANCELLED','last_error'=>'Tidak ada penyusutan neto saat diproses.']);
            }
        }
        return $count;
    }

    private function report_event(string $event): bool
    {
        return in_array($event, [
            'UPSELL_PRIORITY',
            'ATTENDANCE_MISSING_CHECKIN','ATTENDANCE_MISSING_CHECKOUT','ATTENDANCE_MISSING_CHECKOUT_MONTHLY','ATTENDANCE_PENDING_REQUEST',
            'GRABFOOD_STOCK_MISMATCH',
            'COMPONENT_PRODUCTION_TODAY',
            'INVENTORY_MISMATCH','STOCK_DEFICIT_ACTIVE','STOCKOUT_ACTIVE','STAGNANT_STOCK','NEAR_EXPIRY','STOCK_ADJUSTMENT_POSTED',
            'POS_AVAILABILITY_HEALTH','POS_STOCK_COMMIT_HEALTH','INVENTORY_NEGATIVE_STOCK','INVENTORY_USAGE_SPIKE',
            'INVENTORY_WASTE_SPIKE','INVENTORY_UNMATCHED_CONSUMPTION','INVENTORY_OPNAME_PENDING','PURCHASE_PRICE_SPIKE','PURCHASE_SUGGESTION',
            'BONUS_TARGET_PROGRESS',
            'PROCUREMENT_PENDING','POS_CASHIER_SESSION_HEALTH','FINANCE_PAYABLE_DUE','CASH_RECONCILIATION_ALERT',
        ], true);
    }

    private function bonus_target_progress_message(string $date): ?string
    {
        if (!$this->db->table_exists('fin_target_plan') || !$this->db->table_exists('fin_target_plan_line')) return null;
        $ci =& get_instance();
        $ci->load->model('Finance_report_model');
        if (!isset($ci->Finance_report_model) || !method_exists($ci->Finance_report_model, 'get_target_progress_snapshot')) return null;

        $plans = $this->db->select('id,target_scope,date_start,date_end')
            ->from('fin_target_plan')->where('status', 'ACTIVE')
            ->where('date_start <=', $date)->where('date_end >=', $date)
            ->where_in('target_scope', ['DAILY', 'MONTHLY'])
            ->order_by("FIELD(target_scope, 'DAILY', 'MONTHLY')", '', false)
            ->order_by('date_start', 'ASC')->get()->result_array();
        $sections = ['DAILY' => [], 'MONTHLY' => []];
        $scores = ['DAILY' => [], 'MONTHLY' => []];
        $passed = ['DAILY' => 0, 'MONTHLY' => 0];

        foreach ($plans as $plan) {
            $scope = strtoupper((string)$plan['target_scope']);
            if ($scope === 'DAILY' && $plan['date_start'] !== $date) continue;
            $snapshot = $ci->Finance_report_model->get_target_progress_snapshot((int)$plan['id'], $date);
            if (empty($snapshot['ok']) || empty($snapshot['applicable'])) continue;
            $name = trim((string)($snapshot['plan']['target_name'] ?? $snapshot['plan']['plan_name'] ?? '')) ?: 'Target';
            $score = (float)($snapshot['avg_score_percent'] ?? 0);
            $isPassed = !empty($snapshot['all_required_passed']);
            $scores[$scope][] = $score;
            if ($isPassed) $passed[$scope]++;
            $state = $isPassed ? 'LOLOS' : 'BELUM LOLOS';
            $sections[$scope][] = $name . ' · ' . number_format($score, 1, ',', '.') . '% · ' . $state;
            foreach (array_slice((array)($snapshot['lines'] ?? []), 0, 8) as $line) {
                $label = trim((string)($line['metric_label'] ?? '')) ?: 'Indikator';
                $actual = number_format((float)($line['actual_value'] ?? 0), 2, ',', '.');
                $target = number_format((float)($line['target_value'] ?? 0), 2, ',', '.');
                $lineScore = number_format((float)($line['score_percent'] ?? 0), 1, ',', '.');
                $sections[$scope][] = '  - ' . $label . ': ' . $actual . ' / ' . $target . ' (' . $lineScore . '%)';
            }
        }

        if (!$sections['DAILY'] && !$sections['MONTHLY']) return null;
        $lines = ['CAPAIAN TARGET BONUS · ' . date('d-m-Y', strtotime($date))];
        foreach (['DAILY' => 'Target harian', 'MONTHLY' => 'Target bulanan s.d. hari ini'] as $scope => $title) {
            if (!$sections[$scope]) continue;
            $avg = array_sum($scores[$scope]) / max(1, count($scores[$scope]));
            $lines[] = '';
            $lines[] = $title . ': ' . $passed[$scope] . '/' . count($scores[$scope]) . ' lolos · rata-rata capaian ' . number_format($avg, 1, ',', '.') . '%';
            array_push($lines, ...$sections[$scope]);
        }
        $lines[] = '';
        $lines[] = 'Tetap jaga ritme; setiap kontribusi membawa tim lebih dekat ke target.';
        $lines[] = $this->notification_url('payroll/bonus?month=' . substr($date, 0, 7));
        return mb_strcut(implode("\n", $lines), 0, 3600, 'UTF-8');
    }

    private function notification_rule_due(array $rule, DateTimeImmutable $now, int $minimumMinutes = 5): bool
    {
        if (empty($rule['is_enabled'])) return false;
        $mode = strtoupper((string)($rule['delivery_mode'] ?? 'PERIODIC'));
        if ($mode === 'SCHEDULED') {
            $slot = Module_notification::scheduled_slot($rule,$now);
            return $slot !== null && (string)($rule['last_report_scan_at'] ?? '') < $slot;
        }
        $last = strtotime((string)($rule['last_report_scan_at'] ?? '')) ?: 0;
        $interval = max($mode === 'REALTIME' ? $minimumMinutes : 5, (int)($rule['interval_minutes'] ?? 60));
        return $now->getTimestamp() - $last >= $interval * 60;
    }

    private function enqueue_report(string $channel, string $event, int $sourceId, string $revision, string $message): int
    {
        $rule = $this->rules($channel)[$event] ?? [];
        if (empty($rule['is_enabled']) || !$this->allowed($event)) return 0;
        $isRealtime=($rule['delivery_mode']??'PERIODIC')==='REALTIME';
        if (($rule['delivery_mode']??'')==='SCHEDULED' && $event!=='GRABFOOD_STOCK_MISMATCH') {
            $revision .= '|daily-slot:' . (Module_notification::scheduled_slot($rule,new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta'))) ?? 'pending');
        }
        if($isRealtime)$revision='state:'.substr(hash('sha256',$message),0,32);
        $count = 0;
        foreach ($this->live_targets($channel, $rule) as $key => $target) {
            if($isRealtime){
                $this->db->where('channel',$channel)->where('event_code',$event)->where('source_id',max(1,$sourceId))
                    ->where('target_key',(string)$key)->where('status','PENDING')->where('message_text !=',$message)
                    ->not_like('message_text','[UJI NOTIFIKASI]','after')
                    ->update('app_notification_queue',['status'=>'CANCELLED','last_error'=>'Dibatalkan: data notifikasi real-time berubah sebelum terkirim.']);
                $same=$this->db->from('app_notification_queue')->where('channel',$channel)->where('event_code',$event)
                    ->where('source_id',max(1,$sourceId))->where('target_key',(string)$key)->where('message_text',$message)
                    ->where_in('status',['SENT','PENDING','PROCESSING','UNKNOWN'])->limit(1)->count_all_results();
                if($same>0)continue;
            }
            $scheduledScan = ($rule['delivery_mode']??'PERIODIC')==='SCHEDULED' && $event!=='GRABFOOD_STOCK_MISMATCH';
            $count += $this->enqueue($channel, $event, max(1, $sourceId), $key, $target, $message, 0, $revision, [], $scheduledScan);
        }
        return $count;
    }

    public function purchase_price_alert_messages(string $date): array
    {
        $ci =& get_instance();
        $ci->load->model('Purchase_model');
        $rows=[];
        $offset=0;
        do {
            $page=$ci->Purchase_model->list_purchase_price_comparisons(['since'=>$date,'date_to'=>$date,'limit'=>500,'offset'=>$offset]);
            $batch=(array)($page['rows']??[]);
            array_push($rows,...$batch);
            $offset+=count($batch);
        } while (count($batch)===500 && $offset<(int)($page['total']??0));

        $byLocation=['Bar'=>[],'Kitchen'=>[],'Roastery'=>[],'Gudang'=>[]];
        $formatPrice=static fn(float $value):string=>'Rp '.number_format($value,2,',','.');
        $formatChange=static function($change):string {
            if($change===null)return '';
            $change=(float)$change;
            $direction=$change>0?'naik ':($change<0?'turun ':'tetap ');
            return $direction.number_format(abs($change),1,',','.').'%';
        };
        foreach($rows as $item){
            $latest=$item['latest_price']??null;
            $previousChange=$item['previous_change_percent']??null;
            $averageChange=$item['average_change_percent']??null;
            if($latest===null||(($previousChange===null||(float)$previousChange<=0)&&($averageChange===null||(float)$averageChange<=0)))continue;

            $isMaterial=(int)($item['is_material']??0)===1;
            $priceLabel=$isMaterial?'HPP':'harga satuan';
            $name=trim((string)($item['item_name']??''))?:'Barang tanpa nama';
            $unit=trim((string)($item['price_unit']??''));
            $line=$name.': '.$priceLabel.' '.$formatPrice((float)$latest).($unit!==''?' / '.$unit:'');
            if(($item['previous_price']??null)!==null){
                $line.=', sebelumnya '.$formatPrice((float)$item['previous_price']);
                $change=$formatChange($previousChange);
                if($change!=='')$line.=' ('.$change.')';
            }
            if(($item['average_previous_5']??null)!==null){
                $line.=', rerata '.(int)($item['previous_purchase_count']??0).' pembelian '.$formatPrice((float)$item['average_previous_5']);
                $change=$formatChange($averageChange);
                if($change!=='')$line.=' ('.$change.')';
            }

            $division=strtoupper(trim((string)($item['division_name']??'')));
            if(strpos($division,'BAR')!==false)$location='Bar';
            elseif(strpos($division,'KITCHEN')!==false)$location='Kitchen';
            elseif(strpos($division,'ROASTERY')!==false)$location='Roastery';
            elseif($division===''||strpos($division,'GUDANG')!==false||strpos($division,'WAREHOUSE')!==false||strpos($division,'STOREROOM')!==false)$location='Gudang';
            else $location=ucwords(strtolower($division));
            $byLocation[$location][]='- '.$line;
        }

        $locations=['Bar','Kitchen','Roastery','Gudang'];
        foreach(array_keys($byLocation) as $location)if(!in_array($location,$locations,true))$locations[]=$location;
        $header='Lonjakan HPP / harga satuan hari ini ('.date('d-m-Y',strtotime($date)).'):';
        $chunks=[];$current=$header."\n";$hasItems=false;
        foreach($locations as $location){
            if(empty($byLocation[$location]))continue;
            $heading=$location.":\n";
            if($hasItems&&strlen($current)+strlen($heading)>3300){$chunks[]=$current;$current=$header."\n";$hasItems=false;}
            $current.=$heading;
            foreach($byLocation[$location] as $line){
                if($hasItems&&strlen($current)+strlen($line)+1>3300){$chunks[]=$current;$current=$header."\n".$heading;$hasItems=false;}
                $current.=$line."\n";$hasItems=true;
            }
        }
        if($hasItems){$current.="\n".$this->notification_url('purchase/item-price-monitor');$chunks[]=$current;}
        return $chunks;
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
        $localNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $rules=$this->rules($channel);
        $due=[];
        foreach ([
            'UPSELL_PRIORITY',
            'COMPONENT_PRODUCTION_TODAY',
            'INVENTORY_MISMATCH','STOCK_DEFICIT_ACTIVE','STOCKOUT_ACTIVE','STAGNANT_STOCK','NEAR_EXPIRY','STOCK_ADJUSTMENT_POSTED',
            'POS_AVAILABILITY_HEALTH','POS_STOCK_COMMIT_HEALTH','INVENTORY_NEGATIVE_STOCK','INVENTORY_USAGE_SPIKE',
            'INVENTORY_WASTE_SPIKE','INVENTORY_UNMATCHED_CONSUMPTION','INVENTORY_OPNAME_PENDING','PURCHASE_PRICE_SPIKE','PURCHASE_SUGGESTION','BONUS_TARGET_PROGRESS','PROCUREMENT_PENDING','POS_CASHIER_SESSION_HEALTH',
        ] as $event) {
            $rule=$rules[$event] ?? [];
            $minimum=in_array($event,['INVENTORY_MISMATCH','INVENTORY_USAGE_SPIKE','INVENTORY_WASTE_SPIKE'],true)?15:5;
            if ($date === $localNow->format('Y-m-d') && $this->allowed($event) && $this->notification_rule_due($rule,$localNow,$minimum)) $due[$event]=true;
        }
        if (!$due) return 0;
        $revisionFor=static function(string $event)use($rules,$date):string{
            $rule=$rules[$event] ?? [];
            if (($rule['delivery_mode'] ?? '')==='SCHEDULED') return $date.'|scheduled';
            $minimum=in_array($event,['INVENTORY_MISMATCH','INVENTORY_USAGE_SPIKE','INVENTORY_WASTE_SPIKE'],true)?15:5;
            $minutes=($rule['delivery_mode'] ?? 'PERIODIC')==='REALTIME' ? max($minimum,(int)($rule['interval_minutes'] ?? $minimum)) : max(5,(int)($rule['interval_minutes'] ?? 60));
            $slot=(int)floor(time()/($minutes*60));
            return $date . '|slot:' . $slot;
        };
        $url = $this->notification_url('inventory/stock/health');

        if (isset($due['UPSELL_PRIORITY'])) {
            $ci =& get_instance();$ci->load->model('Upsell_model');
            $message=$ci->Upsell_model->notification_message();
            if ($message!=='') $queued+=$this->enqueue_report($channel,'UPSELL_PRIORITY',$dateId,$revisionFor('UPSELL_PRIORITY'),$message."\n".$this->notification_url('pos/upsell'));
        }

        if (isset($due['COMPONENT_PRODUCTION_TODAY'])
            && $this->db->table_exists('inv_component_batch')
            && $this->db->table_exists('inv_component_movement_log')) {
            $productions = $this->db->query("SELECT b.id,b.batch_no,b.batch_date,b.location_type,b.division_id,
                    COALESCE(NULLIF(d.name,''),'Divisi tidak diketahui') AS division_name,
                    COALESCE(NULLIF(c.component_name,''),CONCAT('Component #',c.id)) AS component_name,
                    b.component_id,b.output_qty,COALESCE(u.code,'') AS uom_code,
                    b.total_input_cost,b.unit_cost,m.id AS movement_id,m.movement_datetime,
                    COALESCE((SELECT SUM(x.qty_in-x.qty_out) FROM inv_component_movement_log x
                        WHERE x.component_id=m.component_id AND x.location_type=m.location_type
                          AND COALESCE(x.division_id,0)=COALESCE(m.division_id,0)
                          AND (x.movement_datetime<m.movement_datetime OR (x.movement_datetime=m.movement_datetime AND x.id<m.id))),0) AS stock_before,
                    COALESCE((SELECT SUM(x.qty_in-x.qty_out) FROM inv_component_movement_log x
                        WHERE x.component_id=m.component_id AND x.location_type=m.location_type
                          AND COALESCE(x.division_id,0)=COALESCE(m.division_id,0)
                          AND (x.movement_datetime<m.movement_datetime OR (x.movement_datetime=m.movement_datetime AND x.id<=m.id))),0) AS stock_after
                FROM inv_component_batch b
                JOIN mst_component c ON c.id=b.component_id
                LEFT JOIN mst_operational_division d ON d.id=b.division_id
                LEFT JOIN mst_uom u ON u.id=b.output_uom_id
                JOIN inv_component_movement_log m ON m.source_table='inv_component_batch' AND m.source_id=b.id
                    AND m.component_id=b.component_id AND m.movement_type='PRODUCTION_IN'
                WHERE b.status='POSTED' AND b.batch_date=? AND b.posted_at IS NOT NULL
                ORDER BY d.name,b.location_type,c.component_name,m.movement_datetime,m.id",[$date])->result_array();

            if ($productions) {
                $groups=[];
                foreach($productions as $row) {
                    $location=str_ends_with(strtoupper((string)$row['location_type']),'_EVENT')?'Event':'Reguler';
                    $division=(string)$row['division_name'].' / '.$location;
                    $key=implode(':',[(int)$row['division_id'],(string)$row['location_type'],(int)$row['component_id'],(string)$row['uom_code']]);
                    if(!isset($groups[$division][$key])) {
                        $groups[$division][$key]=[
                            'name'=>(string)$row['component_name'],'qty'=>0.0,'cost'=>0.0,
                            'unit_cost'=>(float)$row['unit_cost'],'uom'=>(string)$row['uom_code'],
                            'before'=>(float)$row['stock_before'],'after'=>(float)$row['stock_after'],
                            'last_movement'=>(int)$row['movement_id'],'batches'=>0,
                        ];
                    }
                    $groups[$division][$key]['qty']+=(float)$row['output_qty'];
                    $groups[$division][$key]['cost']+=(float)$row['total_input_cost'];
                    $groups[$division][$key]['batches']++;
                    if((int)$row['movement_id'] >= $groups[$division][$key]['last_movement']) {
                        $groups[$division][$key]['after']=(float)$row['stock_after'];
                        $groups[$division][$key]['last_movement']=(int)$row['movement_id'];
                    }
                }
                $lines=['PRODUKSI COMPONENT HARI INI ('.date('d-m-Y',strtotime($date)).')'];
                foreach($groups as $division=>$items) {
                    $lines[]='';$lines[]=strtoupper($division).':';
                    foreach($items as $item) {
                        $qty=number_format($item['qty'],2,',','.');
                        $unitCost=$item['qty']>0?$item['cost']/$item['qty']:$item['unit_cost'];
                        $stockBefore=number_format($item['before'],2,',','.');
                        $stockAfter=number_format($item['after'],2,',','.');
                        $value=number_format($item['cost'],0,',','.');
                        $unit=trim($item['uom']);
                        $lines[]='- '.$item['name'].': '.$qty.($unit!==''?' '.$unit:'')
                            .' | Rp '.number_format($unitCost,2,',','.').($unit!==''?' / '.$unit:'')
                            .' | Nilai Rp '.$value
                            .' | Stok '.$stockBefore.' → '.$stockAfter.($unit!==''?' '.$unit:'')
                            .($item['batches']>1?' | '.$item['batches'].' batch':'');
                    }
                }
                $text=implode("\n",$lines)."\n\n".$this->notification_url('production/component-batches');
                $queued+=$this->enqueue_report($channel,'COMPONENT_PRODUCTION_TODAY',$dateId,substr(hash('sha256',$text),0,24),$text);
            } else {
                $this->db->where('channel',$channel)->where('event_code','COMPONENT_PRODUCTION_TODAY')->where('status','PENDING')
                    ->update('app_notification_queue',['status'=>'CANCELLED','last_error'=>'Dibatalkan: tidak ada batch component posted hari ini.']);
            }
        }

        if (isset($due['STOCK_DEFICIT_ACTIVE']) && $this->db->table_exists('inv_stock_deficit')) {
            $details = $this->db->query("SELECT
                    d.stock_domain,
                    MAX(COALESCE(NULLIF(mi.item_name, ''), NULLIF(mm.material_name, ''), NULLIF(mc.component_name, ''), 'Barang tidak diketahui')) AS inventory_name,
                    MAX(u.code) AS uom_code,
                    SUM(d.qty_remaining) AS qty_remaining,
                    SUM(d.qty_remaining * d.estimated_unit_cost) AS estimated_total_value,
                    GROUP_CONCAT(DISTINCT CONCAT(
                        COALESCE(NULLIF(od.name, ''), CASE WHEN d.location_scope = 'WAREHOUSE' THEN 'Gudang' ELSE 'Lokasi lain' END),
                        CASE WHEN COALESCE(d.destination_type, '') <> '' THEN CONCAT(' (', d.destination_type, ')') ELSE '' END
                    ) ORDER BY CONCAT(
                        COALESCE(NULLIF(od.name, ''), CASE WHEN d.location_scope = 'WAREHOUSE' THEN 'Gudang' ELSE 'Lokasi lain' END),
                        CASE WHEN COALESCE(d.destination_type, '') <> '' THEN CONCAT(' (', d.destination_type, ')') ELSE '' END
                    ) SEPARATOR ', ') AS locations
                FROM inv_stock_deficit d
                LEFT JOIN mst_operational_division od ON od.id = d.division_id
                LEFT JOIN mst_item mi ON mi.id = d.item_id
                LEFT JOIN mst_material mm ON mm.id = d.material_id
                LEFT JOIN mst_component mc ON mc.id = d.component_id
                LEFT JOIN mst_uom u ON u.id = d.content_uom_id
                WHERE d.status = 'OPEN' AND d.qty_remaining > 0.0001
                GROUP BY d.stock_domain, LOWER(TRIM(COALESCE(NULLIF(mi.item_name, ''), NULLIF(mm.material_name, ''), NULLIF(mc.component_name, ''), 'Barang tidak diketahui'))), d.content_uom_id
                ORDER BY d.stock_domain, inventory_name")->result_array();
            if ($details) {
                $linesByDomain = ['MATERIAL' => [], 'COMPONENT' => []];
                foreach ($details as $deficit) {
                    $domain = strtoupper((string)($deficit['stock_domain'] ?? '')) === 'COMPONENT' ? 'COMPONENT' : 'MATERIAL';
                    $line = '- ' . (string)($deficit['inventory_name'] ?? 'Barang tidak diketahui');
                    $locations = trim((string)($deficit['locations'] ?? ''));
                    if ($locations !== '') $line .= ' (' . $locations . ')';
                    $line .= ': ' . number_format((float)($deficit['qty_remaining'] ?? 0), 2, ',', '.')
                        . ' ' . (string)($deficit['uom_code'] ?? '')
                        . ' | Rp ' . number_format((float)($deficit['estimated_total_value'] ?? 0), 2, ',', '.');
                    $linesByDomain[$domain][] = $line;
                }
                $lines = [];
                $usedBytes = 100;
                $more = 0;
                foreach (['MATERIAL' => 'Bahan baku', 'COMPONENT' => 'Component'] as $domain => $label) {
                    if (!$linesByDomain[$domain]) continue;
                    $sectionLines = [];
                    foreach ($linesByDomain[$domain] as $line) {
                        if ($usedBytes + strlen($line) + strlen($label) + 90 > 3500) {
                            $more += count($linesByDomain[$domain]) - count($sectionLines);
                            break;
                        }
                        $sectionLines[] = $line;
                        $usedBytes += strlen($line) + 1;
                    }
                    if ($sectionLines) array_push($lines, $label . ':', ...$sectionLines);
                }
                $text = "DEFISIT STOK AKTIF\n\n" . implode("\n", $lines)
                    . ($more > 0 ? "\n... dan {$more} baris lainnya" : '') . "\n\n" . $url;
                $revision = $revisionFor('STOCK_DEFICIT_ACTIVE') . ':' . substr(hash('sha256', $text), 0, 16);
                $queued += $this->enqueue_report($channel, 'STOCK_DEFICIT_ACTIVE', $dateId, $revision, $text);
            }
        }

        if (isset($due['PURCHASE_PRICE_SPIKE']) && $this->db->table_exists('pur_purchase_order_line')) {
            foreach($this->purchase_price_alert_messages($date) as $text){
                $revision='price:'.substr(hash('sha256',$text),0,24);
                $queued+=$this->enqueue_report($channel,'PURCHASE_PRICE_SPIKE',$dateId,$revision,$text);
            }
        }

        if (isset($due['STOCKOUT_ACTIVE']) && $this->db->table_exists('pos_product_availability_cache')) {
            $hiddenCategories=[];
            if($this->db->table_exists('sys_app_config')){
                $settings=$this->db->query("SELECT config_key,config_value FROM sys_app_config WHERE config_group='dashboard' AND config_key LIKE 'prod_live.hidden_cats.%'")->result_array();
                foreach($settings as $setting){$division=substr((string)$setting['config_key'],strlen('prod_live.hidden_cats.'));$hidden=json_decode((string)($setting['config_value']??'[]'),true);$hiddenCategories[$division]=is_array($hidden)?array_map('strval',$hidden):[];}
            }
            $dashboardProducts=$this->db->query("SELECT p.id product_id,p.product_name,pc.name category_name,pd.name division_name,c.outlet_id,c.availability_status,c.bottleneck_name_snapshot FROM pos_product_availability_cache c JOIN mst_product p ON p.id=c.product_id AND p.is_active=1 JOIN mst_product_category pc ON pc.id=p.product_category_id JOIN mst_product_division pd ON pd.id=pc.product_division_id WHERE pd.name<>'EVENT' ORDER BY FIELD(c.availability_status,'OUT','LIMITED','AVAILABLE'),c.estimated_available_qty ASC,pd.name,pc.name,p.product_name LIMIT 300")->result_array();
            $candidates=[];
            foreach($dashboardProducts as $product){
                $division=(string)$product['division_name'];$category=(string)$product['category_name'];
                if(in_array($category,$hiddenCategories[$division]??[],true)||strtoupper((string)$product['availability_status'])!=='OUT')continue;
                $key=(int)$product['outlet_id'].':'.(int)$product['product_id'];$candidates[$key]=$product;
            }
            if($candidates){
                $this->load->library('PosAvailabilityRebuildService',null,'posavailabilityrebuildservice');
                $grouped=[];
                foreach($candidates as $key=>$product){
                    $live=$this->posavailabilityrebuildservice->resolve_live_availability((int)$product['outlet_id'],(int)$product['product_id'],['trigger_context'=>'NOTIFICATION_STOCKOUT']);
                    if(empty($live['ok'])||strtoupper((string)($live['availability_status']??''))!=='OUT')continue;
                    $missing=[];
                    foreach((array)($live['lines']??[]) as $ingredient){
                        if(strtoupper((string)($ingredient['source_role']??'MAIN'))!=='MAIN')continue;
                        if((float)($ingredient['available_qty_live']??0)+0.0001 >= (float)($ingredient['required_qty_per_unit']??0))continue;
                        $name=trim((string)($ingredient['source_name_snapshot']??''));if($name!=='')$missing[$name]=$name;
                    }
                    if(!$missing){$fallback=trim((string)($product['bottleneck_name_snapshot']??''));$missing[$fallback!==''?$fallback:'Resep belum tersedia']=$fallback!==''?$fallback:'Resep belum tersedia';}
                    $division=(string)$product['division_name'];$productId=(int)$product['product_id'];$groupKey=$division.':'.$productId;
                    if(!isset($grouped[$groupKey]))$grouped[$groupKey]=['division'=>$division,'product'=>(string)$product['product_name'],'missing'=>[]];
                    foreach($missing as $name)$grouped[$groupKey]['missing'][$name]=$name;
                }
                if($grouped){
                    uasort($grouped,static fn(array $a,array $b):int=>[$a['division'],$a['product']]<=>[$b['division'],$b['product']]);$sections=[];
                    foreach($grouped as $item)$sections[$item['division']][]='- '.$item['product'].', bahan yang habis: '.implode(', ',$item['missing']);
                    $lines=['PRODUK HABIS POS ('.date('d-m-Y',strtotime($date)).')'];$usedBytes=strlen($lines[0]);$omitted=false;
                    foreach($sections as $division=>$items){$section=[ucwords(strtolower($division)).':',...$items];foreach($section as $line){if($usedBytes+strlen($line)+100>3500){$omitted=true;break 2;}$lines[]=$line;$usedBytes+=strlen($line)+1;}}
                    $text=implode("\n",$lines).($omitted?"\n... rincian lainnya tersedia di dashboard.":'')."\n\n".$this->notification_url('dashboard');
                    $queued += $this->enqueue_report($channel,'STOCKOUT_ACTIVE',$dateId,substr(hash('sha256',$text),0,20),$text);
                }
            }
        }

        if (isset($due['PURCHASE_SUGGESTION']) && $this->db->table_exists('pos_product_availability_cache')
            && $this->db->table_exists('mst_product_recipe') && $this->db->table_exists('mst_component_formula')) {
            $products = $this->db->query("SELECT DISTINCT p.id product_id,p.product_name,p.min_stock,pd.name division_name,c.outlet_id
                FROM pos_product_availability_cache c
                JOIN mst_product p ON p.id=c.product_id AND p.is_active=1
                JOIN mst_product_category pc ON pc.id=p.product_category_id
                JOIN mst_product_division pd ON pd.id=pc.product_division_id
                WHERE (UPPER(c.availability_status) IN ('OUT','LIMITED') OR (p.min_stock > 0 AND c.estimated_available_qty <= p.min_stock)) AND UPPER(pd.name)<>'EVENT'
                ORDER BY FIELD(UPPER(pd.name),'KITCHEN','BAR','ROASTERY'),p.product_name,c.outlet_id")->result_array();
            $componentMaterialNames = [];
            $materialImpact = [];
            if ($products) {
                $this->load->library('PosAvailabilityRebuildService', null, 'posavailabilityrebuildservice');
                foreach ($products as $product) {
                    $live = $this->posavailabilityrebuildservice->resolve_live_availability(
                        (int)$product['outlet_id'], (int)$product['product_id'], ['trigger_context' => 'NOTIFICATION_PURCHASE_SUGGESTION']
                    );
                    $liveQty = max(0.0, (float)($live['estimated_available_qty'] ?? 0));
                    $isBelowMinimum = (float)($product['min_stock'] ?? 0) > 0 && $liveQty <= (float)$product['min_stock'];
                    if (empty($live['ok']) || (!in_array(strtoupper((string)($live['availability_status'] ?? '')), ['OUT', 'LIMITED'], true) && !$isBelowMinimum)) continue;
                    foreach ((array)($live['lines'] ?? []) as $line) {
                        if ((float)($line['available_qty_live'] ?? 0) + 0.0001 >= (float)($line['required_qty_per_unit'] ?? 0)) continue;
                        $type = strtoupper((string)($line['line_type'] ?? ''));
                        $names = [];
                        if ($type === 'MATERIAL') {
                            $name = trim((string)($line['source_name_snapshot'] ?? ''));
                            if ($name !== '') $names[] = $name;
                        } elseif ($type === 'COMPONENT') {
                            $componentId = (int)($line['component_id'] ?? 0);
                            if ($componentId > 0 && !array_key_exists($componentId, $componentMaterialNames)) {
                                $rows = $this->db->query("SELECT DISTINCT COALESCE(NULLIF(m.material_name,''),NULLIF(i.item_name,'')) material_name
                                    FROM mst_component_formula f
                                    LEFT JOIN mst_item i ON i.id=f.material_item_id
                                    LEFT JOIN mst_material m ON m.id=COALESCE(f.material_id,i.material_id)
                                    WHERE f.component_id=? AND UPPER(f.line_type)='MATERIAL'", [$componentId])->result_array();
                                $componentMaterialNames[$componentId] = array_values(array_filter(array_map(static function (array $row): string {
                                    return trim((string)($row['material_name'] ?? ''));
                                }, $rows)));
                            }
                            $names = $componentMaterialNames[$componentId] ?? [];
                        }
                        foreach ($names as $materialName) {
                            $division = strtoupper(trim((string)$product['division_name']));
                            $key = $division . ':' . mb_strtolower($materialName);
                            $materialImpact[$key] ??= ['division' => $division, 'material' => $materialName, 'products' => []];
                            $materialImpact[$key]['products'][(int)$product['product_id']] = (string)$product['product_name'];
                        }
                    }
                }
            }
            if ($materialImpact) {
                $priority = ['KITCHEN' => 0, 'BAR' => 1, 'ROASTERY' => 2];
                uasort($materialImpact, static function (array $a, array $b) use ($priority): int {
                    return (($priority[$a['division']] ?? 3) <=> ($priority[$b['division']] ?? 3))
                        ?: strcasecmp($a['material'], $b['material']);
                });
                $messageLines = ['SARAN PURCHASE HARI INI (' . date('d-m-Y', strtotime($date)) . ')'];
                $lastDivision = '';
                foreach ($materialImpact as $impact) {
                    if ($lastDivision !== $impact['division']) {
                        $lastDivision = $impact['division'];
                        $messageLines[] = ucwords(strtolower($lastDivision)) . ':';
                    }
                    $messageLines[] = '- ' . $impact['material'] . ' | produk terdampak: ' . implode(', ', array_values($impact['products']));
                }
                $messageLines[] = $this->notification_url('dashboard');
                $message = implode("\n", $messageLines);
                $queued += $this->enqueue_report($channel, 'PURCHASE_SUGGESTION', $dateId, substr(hash('sha256', $message), 0, 24), $message);
            }
        }

        if ((isset($due['STAGNANT_STOCK']) || isset($due['NEAR_EXPIRY'])) && $this->db->table_exists('inv_material_fifo_lot') && $this->db->table_exists('inv_component_lot')) {
            $stale = $this->db->query("SELECT COUNT(*) AS lots, COALESCE(SUM(value_balance),0) AS value_total FROM (SELECT qty_balance * unit_cost AS value_balance FROM inv_material_fifo_lot WHERE status='OPEN' AND qty_balance>0.0001 AND receipt_date<=DATE_SUB(?,INTERVAL 30 DAY) UNION ALL SELECT qty_balance * unit_cost AS value_balance FROM inv_component_lot WHERE status='OPEN' AND qty_balance>0.0001 AND receipt_date<=DATE_SUB(?,INTERVAL 30 DAY)) aged_lots", [$date, $date])->row_array();
            if (isset($due['STAGNANT_STOCK']) && (int)($stale['lots'] ?? 0) > 0) {
                $details=$this->db->query("SELECT * FROM (
                    SELECT 'Bahan baku' AS stock_type, COALESCE(NULLIF(m.material_name,''),i.item_name,'Material tidak diketahui') AS item_name, l.lot_no, CASE WHEN l.location_scope='WAREHOUSE' THEN 'Gudang' ELSE COALESCE(l.destination_type,'Divisi') END AS location_name, od.name AS division_name, l.qty_balance AS qty, DATEDIFF(?,l.receipt_date) AS age_days, l.qty_balance*l.unit_cost AS value_balance
                    FROM inv_material_fifo_lot l LEFT JOIN mst_item i ON i.id=l.item_id LEFT JOIN mst_material m ON m.id=l.material_id LEFT JOIN mst_operational_division od ON od.id=l.division_id
                    WHERE l.status='OPEN' AND l.qty_balance>0.0001 AND l.receipt_date<=DATE_SUB(?,INTERVAL 30 DAY)
                    UNION ALL
                    SELECT 'Component', c.component_name, l.lot_no, l.location_type, od.name, l.qty_balance, DATEDIFF(?,l.receipt_date), l.qty_balance*l.unit_cost
                    FROM inv_component_lot l JOIN mst_component c ON c.id=l.component_id LEFT JOIN mst_operational_division od ON od.id=l.division_id
                    WHERE l.status='OPEN' AND l.qty_balance>0.0001 AND l.receipt_date<=DATE_SUB(?,INTERVAL 30 DAY)
                ) aged_lots ORDER BY value_balance DESC, age_days DESC LIMIT 8",[$date,$date,$date,$date])->result_array();
                $lines=[];
                foreach($details as $lot){
                    $location=trim((string)($lot['location_name']??''));
                    if(!empty($lot['division_name'])) $location.=' / '.(string)$lot['division_name'];
                    $lines[]='- '.$lot['stock_type'].': '.$lot['item_name'].' | Lot '.$lot['lot_no'].' | '.$location.' | qty '.number_format((float)$lot['qty'],2,',','.').' | '.(int)$lot['age_days'].' hari | Rp '.number_format((float)$lot['value_balance'],0,',','.');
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
                foreach($healthRows as $issue) {
                    $place=trim((string)($issue['division_name']??'').' / '.(string)($issue['destination_type']??$issue['location_type']??''),' /');
                    $details[]='- '.(string)$issue['inventory_name'].($place!==''?' · '.$place:'')
                        .' | saldo '.number_format((float)$issue['stock_qty'],2,',','.').' vs lot '.number_format((float)$issue['lot_qty'],2,',','.').' '.(string)$issue['uom_code']
                        .' | selisih '.number_format((float)$issue['qty_gap'],2,',','.').' '.(string)$issue['uom_code']
                        .' | nilai Rp '.number_format((float)$issue['value_gap'],2,',','.');
                }
                $text = "Mismatch saldo stok dan lot · periode " . date('m/Y', strtotime($date))
                    . "\nBahan baku: " . (int)($material['mismatch_rows'] ?? 0) . ' profil · selisih absolut ' . number_format((float)($material['absolute_gap'] ?? 0), 2, ',', '.')
                    . "\nComponent: " . (int)($component['mismatch_rows'] ?? 0) . ' profil · selisih absolut ' . number_format((float)($component['absolute_gap'] ?? 0), 2, ',', '.')
                    . "\n\nRincian prioritas (saldo vs lot):\n" . implode("\n", $details)
                    . ($mismatchCount > count($details) ? "\n... dan " . ($mismatchCount - count($details)) . " profil lainnya" : '')
                    . "\n\nPeriksa rekonsiliasi sebelum melakukan repair.\n" . $url;
                $revision = $revisionFor('INVENTORY_MISMATCH') . ':' . substr(hash('sha256', $text), 0, 16);
                $queued += $this->enqueue_report($channel, 'INVENTORY_MISMATCH', $dateId, $revision, $text);
            }
        }

        if (isset($due['STOCK_ADJUSTMENT_POSTED'])) {
            $adjustmentSections=[];
            $formatQty=static function(float $qty):string{return rtrim(rtrim(number_format($qty,2,',','.'),'0'),',');};
            $formatReason=static function($reason):string{$reason=trim(str_replace('_',' ',(string)$reason));return $reason!==''?ucwords(strtolower($reason)):'';};
            $appendAdjustment=function(string $division,string $kind,string $name,string $type,$reason,float $qty,string $unit,float $unitCost,string $note)use(&$adjustmentSections,$formatQty,$formatReason):void{
                if(abs($qty)<0.0001)return;
                $division=trim($division)?:'Divisi tidak diketahui';
                $reasonLabel=$formatReason($reason);
                $label=$type.($reasonLabel!==''?': '.$reasonLabel:'');
                $entry='- '.$name.' | '.$label.' | '.$formatQty(abs($qty)).($unit!==''?' '.$unit:'').' | Rp '.number_format(abs($qty*$unitCost),0,',','.').',-';
                $note=trim(preg_replace('/\\s+/u',' ',str_replace(["\r","\n"],' ',$note))??$note);
                if($note!=='')$entry.=' | "'.str_replace('"','\\"',$note).'"';
                $adjustmentSections[$division][$kind][]=$entry;
            };
            if($this->db->table_exists('inv_stock_adjustment')){
                $lines=$this->db->query("SELECT a.stock_scope,a.destination_type,a.notes header_note,d.name division_name,l.*,COALESCE(i.item_name,m.material_name,l.profile_name,'Bahan baku') item_name FROM inv_stock_adjustment a JOIN inv_stock_adjustment_line l ON l.adjustment_id=a.id LEFT JOIN mst_item i ON i.id=l.item_id LEFT JOIN mst_material m ON m.id=l.material_id LEFT JOIN mst_operational_division d ON d.id=a.division_id WHERE a.status='POSTED' AND DATE(a.posted_at)=? ORDER BY d.name,a.destination_type,l.line_no",[$date])->result_array();
                foreach($lines as $line){
                    $division=trim((string)($line['division_name']??'').(!empty($line['destination_type'])?' / '.$line['destination_type']:''));
                    $name=trim((string)$line['item_name'].(!empty($line['profile_brand'])?' / '.$line['profile_brand']:''));$unit=(string)($line['profile_content_uom_code']??'');$note=(string)($line['note']?:$line['header_note']);$cost=(float)$line['unit_cost'];
                    foreach([['qty_adjustment_plus_content','Penambahan','adjustment_plus_reason_code'],['qty_variance_content','Koreksi','variance_reason_code'],['qty_waste_content','WASTE','waste_reason_code'],['qty_spoil_content','SPOIL','spoil_reason_code'],['qty_process_loss_content','PROCESS LOSS','process_loss_reason_code']] as [$column,$type,$reasonColumn])$appendAdjustment($division,'Bahan Baku',$name,$type,$line[$reasonColumn]??'',(float)($line[$column]??0),$unit,$cost,$note);
                    if((float)$line['deficit_settled_qty_content']>0)$appendAdjustment($division,'Bahan Baku',$name,'TUTUP DEFISIT','',(float)$line['deficit_settled_qty_content'],$unit,$cost,$note);
                }
            }
            if($this->db->table_exists('inv_component_adjustment') && $this->db->table_exists('inv_component_adjustment_line')){
                $lines=$this->db->query("SELECT a.location_type,a.notes header_note,d.name division_name,l.*,c.component_name,u.code uom_code FROM inv_component_adjustment a JOIN inv_component_adjustment_line l ON l.adjustment_id=a.id JOIN mst_component c ON c.id=l.component_id LEFT JOIN mst_uom u ON u.id=l.uom_id LEFT JOIN mst_operational_division d ON d.id=a.division_id WHERE a.status='POSTED' AND DATE(a.posted_at)=? ORDER BY d.name,a.location_type,l.id",[$date])->result_array();
                foreach($lines as $line){
                    $division=trim((string)($line['division_name']??'').(!empty($line['location_type'])?' / '.$line['location_type']:''));$name=(string)$line['component_name'];$unit=(string)($line['uom_code']??'');$note=(string)($line['note']?:$line['header_note']);$cost=(float)$line['unit_cost'];
                    foreach([['qty_adjust_pos','Penambahan','adjustment_plus_reason_code'],['qty_adjust_neg','Koreksi','adjustment_minus_reason_code'],['qty_waste','WASTE','waste_reason_code'],['qty_spoil','SPOIL','spoil_reason_code']] as [$column,$type,$reasonColumn])$appendAdjustment($division,'Component',$name,$type,$line[$reasonColumn]??'',(float)($line[$column]??0),$unit,$cost,$note);
                    if((float)$line['deficit_settled_qty']>0)$appendAdjustment($division,'Component',$name,'TUTUP DEFISIT','',(float)$line['deficit_settled_qty'],$unit,$cost,$note);
                }
            }
            if ($adjustmentSections) {
                $bodyLines=[];$headerText='ADJUSTMENT HARI INI ('.date('d-m-Y',strtotime($date)).")\n";$footer="\n\n".$this->notification_url('inventory/stock/adjustment');$bytes=strlen($headerText)+strlen($footer);$omittedDetails=false;
                foreach($adjustmentSections as $division=>$kinds){$groupLines=[strtoupper($division).':'];foreach(['Bahan Baku','Component'] as $kind){if(empty($kinds[$kind]))continue;$groupLines[]=$kind.':';foreach($kinds[$kind] as $entry)$groupLines[]=$entry;}
                    foreach($groupLines as $line){if($bytes+strlen($line)+1>3500){$omittedDetails=true;break 2;}$bodyLines[]=$line;$bytes+=strlen($line)+1;}}
                $text=$headerText.implode("\n",$bodyLines).($omittedDetails?"\n... rincian lainnya lihat halaman adjustment.":'').$footer;
                $revision='today:'.$date.':'.substr(hash('sha256',$text),0,20);
                $queued += $this->enqueue_report($channel, 'STOCK_ADJUSTMENT_POSTED', $dateId, $revision, $text);
            }
        }

        if (isset($due['POS_AVAILABILITY_HEALTH']) && $this->db->table_exists('pos_product_availability_queue')) {
            $monthStart = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))
                ->modify('first day of this month')->setTime(0, 0, 0);
            $nextMonthStart = $monthStart->modify('+1 month');
            // Age alone does not invalidate a clean OUT/LIMITED cache; stock changes mark cache dirty.
            $queue=$this->db->query("SELECT SUM(q.status='FAILED') AS failed, SUM(q.status IN ('QUEUED','PROCESSING') AND q.run_after < DATE_SUB(NOW(),INTERVAL 10 MINUTE)) AS overdue FROM pos_product_availability_queue q JOIN mst_product p ON p.id=q.product_id AND p.is_active=1")->row_array();
            $cache=['dirty'=>0];
            if ($this->db->table_exists('pos_product_availability_cache')) {
                $cache=$this->db->query("SELECT SUM(c.is_dirty=1) AS dirty FROM pos_product_availability_cache c JOIN mst_product p ON p.id=c.product_id AND p.is_active=1")->row_array();
            }
            $probe=['mismatches'=>0];
            if ($this->db->table_exists('pos_product_availability_probe')) {
                $probe=$this->db->query("SELECT COUNT(*) AS mismatches FROM pos_product_availability_probe x JOIN mst_product p ON p.id=x.product_id AND p.is_active=1 WHERE x.mismatch_flag=1 AND x.created_at >= ? AND x.created_at < ?",[$monthStart->format('Y-m-d H:i:s'),$nextMonthStart->format('Y-m-d H:i:s')])->row_array();
            }
            $total=(int)($queue['failed']??0)+(int)($queue['overdue']??0)+(int)($cache['dirty']??0)+(int)($probe['mismatches']??0);
            if ($total>0) {
                $issues=[];
                $queueDetails=$this->db->query("SELECT q.id,q.status,q.attempts,q.last_error,p.product_name,o.outlet_name FROM pos_product_availability_queue q JOIN mst_product p ON p.id=q.product_id AND p.is_active=1 JOIN pos_outlet o ON o.id=q.outlet_id WHERE q.status='FAILED' OR (q.status IN ('QUEUED','PROCESSING') AND q.run_after<DATE_SUB(NOW(),INTERVAL 10 MINUTE)) ORDER BY (q.status='FAILED') DESC,q.updated_at LIMIT 6")->result_array();
                foreach($queueDetails as $item) $issues[]='- Queue #'.$item['id'].' '.$item['status'].' | '.$item['product_name'].' @ '.$item['outlet_name'].(!empty($item['last_error'])?' | '.mb_substr((string)$item['last_error'],0,100):'');
                if($this->db->table_exists('pos_product_availability_probe')){
                    $probeDetails=$this->db->query("SELECT p.product_name,o.outlet_name,x.cache_status,x.cache_qty,x.live_status,x.live_qty FROM pos_product_availability_probe x JOIN mst_product p ON p.id=x.product_id AND p.is_active=1 JOIN pos_outlet o ON o.id=x.outlet_id WHERE x.mismatch_flag=1 AND x.created_at>=? AND x.created_at<? ORDER BY x.created_at DESC LIMIT 5",[$monthStart->format('Y-m-d H:i:s'),$nextMonthStart->format('Y-m-d H:i:s')])->result_array();
                    foreach($probeDetails as $item) $issues[]='- Mismatch '.$item['product_name'].' @ '.$item['outlet_name'].' | cache '.$item['cache_status'].' '.number_format((float)$item['cache_qty'],2,',','.').' vs live '.$item['live_status'].' '.number_format((float)$item['live_qty'],2,',','.');
                }
                if($this->db->table_exists('pos_product_availability_cache')){
                    $cacheDetails=$this->db->query("SELECT p.product_name,o.outlet_name,c.availability_status,c.is_dirty,c.computed_at FROM pos_product_availability_cache c JOIN mst_product p ON p.id=c.product_id AND p.is_active=1 JOIN pos_outlet o ON o.id=c.outlet_id WHERE c.is_dirty=1 ORDER BY c.computed_at LIMIT 5")->result_array();
                    foreach($cacheDetails as $item) $issues[]='- Cache '.$item['product_name'].' @ '.$item['outlet_name'].' | DIRTY | '.$item['availability_status'];
                }
                $text="Health ketersediaan POS perlu diperiksa · ".$monthStart->format('m/Y')."\nQueue gagal: ".(int)($queue['failed']??0)." | antrean >10 menit: ".(int)($queue['overdue']??0)."\nCache dirty: ".(int)($cache['dirty']??0)." | mismatch bulan ini: ".(int)($probe['mismatches']??0)."\n".($issues?"\nRincian masalah:\n".implode("\n",$issues)."\n":'').$this->notification_url('pos/availability-queue');
                $queued += $this->enqueue_report($channel,'POS_AVAILABILITY_HEALTH',$dateId,$revisionFor('POS_AVAILABILITY_HEALTH'),$text);
            } else {
                // A resolved condition must not remain in the outbound queue as a stale warning.
                $this->db->where('channel',$channel)->where('event_code','POS_AVAILABILITY_HEALTH')
                    ->where('source_id',$dateId)->where('status','PENDING')
                    ->update('app_notification_queue',['status'=>'CANCELLED','last_error'=>'Dibatalkan: tidak ada masalah availability POS yang masih aktif bulan ini.']);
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

        if (isset($due['BONUS_TARGET_PROGRESS'])) {
            $text = $this->bonus_target_progress_message($date);
            if ($text !== null) {
                $queued += $this->enqueue_report($channel, 'BONUS_TARGET_PROGRESS', $dateId, $revisionFor('BONUS_TARGET_PROGRESS'), $text);
            } else {
                $this->db->where('channel', $channel)->where('event_code', 'BONUS_TARGET_PROGRESS')->where('status', 'PENDING')
                    ->update('app_notification_queue', ['status' => 'CANCELLED', 'last_error' => 'Dibatalkan: tidak ada target bonus aktif untuk tanggal ini.']);
            }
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
        $checkinHistoryStart = $now->modify('-2 days')->format('Y-m-d');
        $checkinInterval=max(5,(int)($notificationRules['ATTENDANCE_MISSING_CHECKIN']['interval_minutes'] ?? 30))*60;
        $checkoutInterval=max(15,(int)($notificationRules['ATTENDANCE_MISSING_CHECKOUT']['interval_minutes'] ?? 15))*60;
        $requestExclusion = $this->db->table_exists('att_pending_request')
            ? " AND NOT EXISTS (SELECT 1 FROM att_pending_request pr WHERE pr.employee_id=ss.employee_id AND pr.request_date=ss.schedule_date AND pr.status IN ('PENDING','APPROVED'))"
            : '';
        $rows = $this->db->query("SELECT ss.employee_id, ss.schedule_date, ss.shift_id, s.shift_name, s.start_time, s.end_time, s.is_overnight, s.grace_late_minute, e.employee_name, e.division_id, d.division_name, ad.checkin_at, ad.checkout_at FROM att_shift_schedule ss JOIN att_shift s ON s.id=ss.shift_id JOIN org_employee e ON e.id=ss.employee_id AND e.is_active=1 LEFT JOIN org_division d ON d.id=e.division_id LEFT JOIN att_daily ad ON ad.employee_id=ss.employee_id AND ad.attendance_date=ss.schedule_date WHERE ss.schedule_date BETWEEN ? AND ? AND (ad.checkin_at IS NULL OR ad.checkout_at IS NULL){$requestExclusion} ORDER BY ss.schedule_date, s.start_time, e.employee_name", [$monthStart, $date])->result_array();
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
                    if ($row['schedule_date'] >= $checkinHistoryStart) {
                        $key=$base;
                        $historyIn[$key]['date']=$row['schedule_date'];
                        $historyIn[$key]['shift']=$row['shift_name'];
                        $historyIn[$key]['division']=$row['division_name']?:'Tanpa divisi';
                        $historyIn[$key]['names'][]=$row['employee_name'];
                    }
                }
            }
            $checkoutReminderStart = $endDate->modify('+15 minutes');
            if (empty($row['checkout_at']) && $now >= $checkoutReminderStart) {
                if ($endDate->format('Y-m-d') === $date) {
                    $bucket=max(0,(int)floor(($now->getTimestamp()-$checkoutReminderStart->getTimestamp())/$checkoutInterval));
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
            if (!$this->notification_rule_due($notificationRules['ATTENDANCE_MISSING_CHECKIN']??[],$now,5)) continue;
            $names = array_slice(array_unique($group['names']), 0, 35);
            $reminder = !empty($group['final']) ? 'Shift hari ini sudah berakhir; absensi masuk masih belum tercatat.' : 'Diingatkan tiap ' . max(5,(int)($notificationRules['ATTENDANCE_MISSING_CHECKIN']['interval_minutes'] ?? 30)) . ' menit sampai jadwal pulang.';
            $text = "Belum record absen masuk\nTanggal: {$group['date']} | Shift: {$group['shift']} | Divisi: {$group['division']}\nPegawai: " . implode(', ', $names) . (count($group['names']) > 35 ? ' dan lainnya' : '') . "\n{$reminder}\n" . $this->notification_url('attendance/daily');
            $queued += $this->enqueue_report($channel, 'ATTENDANCE_MISSING_CHECKIN', $group['shift_id'], $key, $text);
        }
        foreach ($missingOut as $key => $group) {
            if (!$this->notification_rule_due($notificationRules['ATTENDANCE_MISSING_CHECKOUT']??[],$now,5)) continue;
            $text = "Belum record absen pulang hari ini\nTanggal: {$group['date']} | Shift: {$group['shift']} | Divisi: {$group['division']}\nPegawai: " . implode(', ', array_slice(array_unique($group['names']), 0, 35)) . (count($group['names']) > 35 ? ' dan lainnya' : '') . "\nPemeriksaan dimulai 15 menit setelah jadwal pulang; pengingat berikutnya tiap " . max(15,(int)($notificationRules['ATTENDANCE_MISSING_CHECKOUT']['interval_minutes'] ?? 15)) . " menit.\n" . $this->notification_url('attendance/daily');
            $queued += $this->enqueue_report($channel, 'ATTENDANCE_MISSING_CHECKOUT', $group['shift_id'], $key, $text);
        }
        foreach ([
            'ATTENDANCE_MISSING_CHECKIN'=>$historyIn,
            'ATTENDANCE_MISSING_CHECKOUT_MONTHLY'=>$historyOut,
        ] as $event=>$groups) {
            if(!$groups || !$this->notification_rule_due($notificationRules[$event]??[],$now,5)) continue;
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
            $headline=$event==='ATTENDANCE_MISSING_CHECKIN'?'Belum record absen masuk (3 hari terakhir)':'Belum record absen pulang bulan ini';
            $periodStart=$event==='ATTENDANCE_MISSING_CHECKIN'?$checkinHistoryStart:$monthStart;
            $body=$headline."\nBelum tercatat: {$total} pegawai aktif pada {$groupCount} jadwal sejak {$periodStart}.\nRincian:\n".implode("\n",$detailLines).($hiddenGroups>0?"\n... dan {$hiddenGroups} jadwal lainnya":"")."\nLengkapi/koreksi data melalui absensi harian.\n".$this->notification_url('attendance/daily');
            $revision='history:'.$date.':'.substr(hash('sha256',$body),0,24);
            $queued+=$this->enqueue_report($channel,$event,(int)$now->format('Ymd'),$revision,$body);
        }
        foreach (['ATTENDANCE_MISSING_CHECKIN','ATTENDANCE_MISSING_CHECKOUT','ATTENDANCE_MISSING_CHECKOUT_MONTHLY'] as $event) {
            if ($this->notification_rule_due($notificationRules[$event]??[],$now,5)) {
                $this->db->where('channel',$channel)->where('event_code',$event)
                    ->update('app_notification_rule',['last_report_scan_at'=>$now->format('Y-m-d H:i:s')]);
            }
        }
        return $queued;
    }

    private function discover_reports(string $channel): int
    {
        $queued = 0;
        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $attendanceRules=$this->rules($channel);
        foreach (['ATTENDANCE_MISSING_CHECKIN','ATTENDANCE_MISSING_CHECKOUT','ATTENDANCE_MISSING_CHECKOUT_MONTHLY'] as $event) {
            if ($this->allowed($event) && $this->notification_rule_due($attendanceRules[$event]??[],$now,5)) {
                $queued += $this->report_attendance($channel, $now);
                break;
            }
        }
        $rules = $this->rules($channel);
        $event='ATTENDANCE_PENDING_REQUEST';
        $rule=$rules[$event] ?? [];
        $mode=$rule['delivery_mode'] ?? 'PERIODIC';
        if ($this->allowed($event) && $this->notification_rule_due($rule,$now,5) && $this->db->table_exists('att_pending_request')) {
            $monthStart=$now->format('Y-m-01'); $monthEnd=$now->format('Y-m-t');
            $pendingRows=$this->db->query("SELECT r.id,r.request_date,r.request_type,e.employee_name FROM att_pending_request r JOIN org_employee e ON e.id=r.employee_id WHERE r.status='PENDING' AND r.request_date BETWEEN ? AND ? ORDER BY r.request_date ASC,r.id ASC",[$monthStart,$monthEnd])->result_array();
            $pending=['total'=>count($pendingRows),'last_id'=>0];
            foreach($pendingRows as $pendingRow) $pending['last_id']=max((int)$pending['last_id'],(int)$pendingRow['id']);
            if ((int)($pending['total'] ?? 0)>0) {
                $stamp=$mode==='REALTIME' ? $now->format('Y-m-d').'|state:'.(int)$pending['total'].'|last:'.(int)$pending['last_id'] : ($mode==='SCHEDULED'?$now->format('Y-m-d').'|scheduled':$now->format('Y-m-d H:i'));
                $details=[];
                foreach(array_slice($pendingRows,0,20) as $pendingRow) {
                    $details[]='- '.(string)$pendingRow['employee_name'].' | '.date('d/m',strtotime((string)$pendingRow['request_date'])).' | '.str_replace('_',' ',(string)$pendingRow['request_type']);
                }
                $omitted=max(0,(int)$pending['total']-count($details));
                $message="Pengajuan absensi menunggu verifikasi\n".(int)$pending['total']." pengajuan masih PENDING bulan ini:\n".implode("\n",$details).($omitted>0?"\n... dan {$omitted} pengajuan lainnya":'')."\n".$this->notification_url('attendance/pending-requests');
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
            $result['queued'] += $this->discover_roastery_orders($channel);
            $result['queued'] += $this->discover_web_activity($channel);
            $result['queued'] += $this->discover_shrinkage($channel);
            $result['queued'] += $this->discover_reports($channel);
            $rows = $this->db->from('app_notification_queue')->where('channel', $channel)->where('status', 'PENDING')->group_start()->where('scheduled_at IS NULL',null,false)->or_where('scheduled_at <=',date('Y-m-d H:i:s'))->group_end()->order_by("CASE WHEN message_text LIKE '[UJI NOTIFIKASI]%' THEN 0 ELSE 1 END", '', false)->order_by('id')->limit(10)->get()->result_array();
            $started = microtime(true);
            foreach ($rows as $row) {
                if (microtime(true) - $started > 40) break;
                $canonicalMessage=$this->canonicalize_message_urls((string)$row['message_text']);
                if($canonicalMessage!==(string)$row['message_text']){
                    $this->db->where('id',(int)$row['id'])->where('status','PENDING')->update('app_notification_queue',['message_text'=>$canonicalMessage]);
                    $row['message_text']=$canonicalMessage;
                }
                $isTest = strpos((string)$row['message_text'], '[UJI NOTIFIKASI]') === 0;
                $rule = $this->rules($channel)[$row['event_code']] ?? [];
                $targets = $isTest ? $this->available_targets($channel) : ($rule ? $this->live_targets($channel, $rule) : []);
                $valid = ($isTest || !empty($rule['is_enabled'])) && $this->allowed($row['event_code'])
                    && isset($targets[$row['target_key']]) && $targets[$row['target_key']]['destination'] === $row['destination'];
                if ($isTest && $valid && $row['event_code'] === 'DAILY_SALES') {
                    require_once APPPATH . 'libraries/Daily_sales_pdf.php';
                    try {
                        Daily_sales_pdf::assertAttachment(['path' => $row['attachment_path'], 'name' => $row['attachment_name']]);
                    } catch (RuntimeException $error) {
                        $valid = false;
                    }
                }
                if (!$isTest && $valid && $row['event_code'] === 'DIVISION_REQUEST') {
                    $source = $this->db->select('status')->from('pur_division_request')->where('id', $row['source_id'])->get()->row_array();
                    $valid = $source && in_array($source['status'], ['SUBMITTED', 'VERIFIED'], true);
                } elseif (!$isTest && $valid && $row['event_code'] === 'DAILY_SALES') {
                    // A report is a snapshot, not a pos_order ID. Never apply the order cutoff to it.
                    require_once APPPATH . 'libraries/Daily_sales_pdf.php';
                    try {
                        Daily_sales_pdf::assertAttachment(['path' => $row['attachment_path'], 'name' => $row['attachment_name']]);
                        $valid = $channel === 'WA';
                    } catch (RuntimeException $error) {
                        $valid = false;
                    }
                } elseif (!$isTest && $valid && $row['event_code']==='SHRINKAGE_POSTED') {
                    $source=$this->shrinkage_source((int)$row['source_id']);
                    $valid=$source && $source['status']==='POSTED' && !empty($rule['event_start_at']) && $source['posted_at']>=$rule['event_start_at'];
                } elseif (!$isTest && $valid && in_array($row['event_code'],['WEB_ROASTERY_CART','WEB_ROASTERY_CHECKOUT','WEB_MEMBER_CART','WEB_MEMBER_CHECKOUT'],true)) {
                    $types=['WEB_ROASTERY_CART'=>'roastery_add','WEB_ROASTERY_CHECKOUT'=>'roastery_checkout','WEB_MEMBER_CART'=>'member_add','WEB_MEMBER_CHECKOUT'=>'member_checkout'];
                    $source=$this->db->get_where('web_traffic_shop_event',['id'=>(int)$row['source_id'],'event_code'=>$types[$row['event_code']]])->row_array();
                    $valid=$source && !empty($rule['event_start_at']) && $source['event_minute']>=$rule['event_start_at'];
                } elseif (!$isTest && $valid && $this->report_event((string)$row['event_code'])) {
                    // Reports are immutable snapshots keyed by their own date/shift window, not POS order IDs.
                    $valid = (int)$row['source_id'] > 0;
                } elseif (!$isTest && $valid) {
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

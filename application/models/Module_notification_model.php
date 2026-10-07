<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Module_notification.php';

class Module_notification_model extends CI_Model
{
    private bool $schemaReady = false;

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
            'DIVISION_REQUEST' => 'PROCUREMENT', 'DAILY_SALES' => 'SALES_REPORTING',
            'ATTENDANCE_MISSING_CHECKIN' => 'ATTENDANCE', 'ATTENDANCE_MISSING_CHECKOUT' => 'ATTENDANCE',
            'ATTENDANCE_PENDING_REQUEST' => 'ATTENDANCE',
            'INVENTORY_MISMATCH' => 'INVENTORY_RECON', 'STOCK_DEFICIT_ACTIVE' => 'INVENTORY_RECON',
            'STOCKOUT_ACTIVE' => 'INVENTORY_WAREHOUSE', 'STAGNANT_STOCK' => 'INVENTORY_WAREHOUSE',
            'NEAR_EXPIRY' => 'INVENTORY_WAREHOUSE', 'STOCK_ADJUSTMENT_POSTED' => 'INVENTORY_RECON',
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
        if (in_array($event, ['SELF_ORDER','ONLINE_ORDER','DIVISION_REQUEST','DAILY_SALES'], true)) return ['REALTIME', 15];
        if (in_array($event, ['ATTENDANCE_MISSING_CHECKOUT','ATTENDANCE_MISSING_CHECKIN'], true)) return ['PERIODIC', 30];
        if (in_array($event, ['ATTENDANCE_PENDING_REQUEST','STOCK_DEFICIT_ACTIVE','STOCKOUT_ACTIVE','STOCK_ADJUSTMENT_POSTED'], true)) return ['PERIODIC', 60];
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
        $message = Module_notification::message('DIVISION_REQUEST', $header, $detail['lines'], site_url('procurement/division-po-sr/detail/' . $id));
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
                . site_url('pos/reports/daily-sales?' . http_build_query($filters));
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
        foreach (['SELF_ORDER' => 'SELF_ORDER', 'ONLINE_ORDER' => 'DELIVERY'] as $event => $orderChannel) {
            $rule = $this->rules($channel)[$event];
            if (empty($rule['is_enabled']) || !$this->allowed($event)) continue;
            foreach ($this->live_targets($channel, $rule) as $key => $target) {
                $rows = $this->db->query("SELECT o.*, po.outlet_name FROM pos_order o LEFT JOIN pos_outlet po ON po.id=o.outlet_id WHERE o.order_channel=? AND o.id>? AND o.status NOT IN ('VOID','CANCELLED','REJECTED','REFUND_FULL') AND EXISTS (SELECT 1 FROM pos_order_line l WHERE l.order_id=o.id AND l.qty>0 AND l.line_status NOT IN ('VOID','REFUNDED_FULL')) AND NOT EXISTS (SELECT 1 FROM app_notification_queue q WHERE q.channel=? AND q.event_code=? AND q.source_id=o.id AND q.target_key=?) ORDER BY o.id LIMIT 30", [$orderChannel, (int)$rule['order_start_id'], $channel, $event, $key])->result_array();
                foreach ($rows as $header) {
                    $id = (int)$header['id'];
                    $lines = $this->db->select('COALESCE(b.bundle_name,p.product_name,\'Item\') AS product_name,l.qty', false)
                        ->from('pos_order_line l')->join('mst_product p', 'p.id=l.product_id', 'left')
                        ->join('pos_product_bundle b', 'b.id=l.bundle_id', 'left')->where('l.order_id', $id)
                        ->where('l.line_type !=', 'BUNDLE_ITEM')->where('l.line_status !=', 'VOID')
                        ->order_by('l.id')->limit(13)->get()->result_array();
                    $url = site_url($event === 'SELF_ORDER' ? 'pos/self-order/orders' : 'pos/online-food/orders');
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
            'INVENTORY_MISMATCH','STOCK_DEFICIT_ACTIVE','STOCKOUT_ACTIVE','STAGNANT_STOCK','NEAR_EXPIRY','STOCK_ADJUSTMENT_POSTED',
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

    private function report_inventory(string $channel, string $date): int
    {
        $queued = 0;
        $dateId = (int)str_replace('-', '', $date);
        $rules=$this->rules($channel);
        $due=[];
        foreach (['INVENTORY_MISMATCH','STOCK_DEFICIT_ACTIVE','STOCKOUT_ACTIVE','STAGNANT_STOCK','NEAR_EXPIRY','STOCK_ADJUSTMENT_POSTED'] as $event) {
            $rule=$rules[$event] ?? [];
            $last=strtotime((string)($rule['last_report_scan_at'] ?? '')) ?: 0;
            $minimum=$event==='INVENTORY_MISMATCH'?15:5;
            $interval=($rule['delivery_mode'] ?? 'PERIODIC')==='REALTIME' ? max($minimum,(int)($rule['interval_minutes'] ?? $minimum)) : max(5,(int)($rule['interval_minutes'] ?? 60));
            if (!empty($rule['is_enabled']) && $this->allowed($event) && time()-$last >= $interval*60) $due[$event]=true;
        }
        if (!$due) return 0;
        $revisionFor=static function(string $event)use($rules):string{
            $rule=$rules[$event] ?? [];
            $minimum=$event==='INVENTORY_MISMATCH'?15:5;
            $minutes=($rule['delivery_mode'] ?? 'PERIODIC')==='REALTIME' ? max($minimum,(int)($rule['interval_minutes'] ?? $minimum)) : max(5,(int)($rule['interval_minutes'] ?? 60));
            $slot=(int)floor(time()/($minutes*60));
            return date('Y-m-d') . '|slot:' . $slot;
        };
        $url = site_url('inventory/stock/health');

        if (isset($due['STOCK_DEFICIT_ACTIVE']) && $this->db->table_exists('inv_stock_deficit')) {
            $row = $this->db->query("SELECT COUNT(*) AS rows_count, COALESCE(SUM(qty_remaining),0) AS qty, COALESCE(SUM(estimated_total_value),0) AS value_total FROM inv_stock_deficit WHERE status='OPEN' AND qty_remaining > 0.0001")->row_array();
            if ((int)($row['rows_count'] ?? 0) > 0) {
                $text = "Defisit stok aktif\n" . (int)$row['rows_count'] . ' baris; sisa qty ' . number_format((float)$row['qty'], 2, ',', '.') . '; estimasi Rp ' . number_format((float)$row['value_total'], 0, ',', '.') . "\n" . $url;
                $queued += $this->enqueue_report($channel, 'STOCK_DEFICIT_ACTIVE', $dateId, $revisionFor('STOCK_DEFICIT_ACTIVE'), $text);
            }
        }

        if (isset($due['STOCKOUT_ACTIVE']) && $this->db->table_exists('pos_product_availability_cache')) {
            $row = $this->db->query("SELECT COUNT(DISTINCT CASE WHEN availability_status='OUT' THEN product_id END) AS out_count, COUNT(DISTINCT CASE WHEN availability_status='LIMITED' THEN product_id END) AS limited_count, COUNT(DISTINCT product_id) AS products FROM pos_product_availability_cache WHERE availability_status IN ('OUT','LIMITED') AND is_dirty=0")->row_array();
            if ((int)($row['products'] ?? 0) > 0) {
                $text = "Status ketersediaan produk POS\nHabis: " . (int)$row['out_count'] . ' | Terbatas: ' . (int)$row['limited_count'] . "\nSumber: cache availability yang tidak dirty. Periksa hasil hitung ulang bila data lama.\n" . site_url('pos');
                $queued += $this->enqueue_report($channel, 'STOCKOUT_ACTIVE', $dateId, $revisionFor('STOCKOUT_ACTIVE'), $text);
            }
        }

        if ((isset($due['STAGNANT_STOCK']) || isset($due['NEAR_EXPIRY'])) && $this->db->table_exists('inv_material_fifo_lot') && $this->db->table_exists('inv_component_lot')) {
            $stale = $this->db->query("SELECT COUNT(*) AS lots, COALESCE(SUM(value_balance),0) AS value_total FROM (SELECT qty_balance * unit_cost AS value_balance FROM inv_material_fifo_lot WHERE status='OPEN' AND qty_balance>0.0001 AND receipt_date<=DATE_SUB(?,INTERVAL 30 DAY) UNION ALL SELECT qty_balance * unit_cost AS value_balance FROM inv_component_lot WHERE status='OPEN' AND qty_balance>0.0001 AND receipt_date<=DATE_SUB(?,INTERVAL 30 DAY)) aged_lots", [$date, $date])->row_array();
            if (isset($due['STAGNANT_STOCK']) && (int)($stale['lots'] ?? 0) > 0) {
                $text = "Stok lot mengendap (>=30 hari)\n" . (int)$stale['lots'] . ' lot; nilai tercatat sekitar Rp ' . number_format((float)$stale['value_total'], 0, ',', '.') . "\n" . site_url('inventory/stock/health');
                $queued += $this->enqueue_report($channel, 'STAGNANT_STOCK', $dateId, $revisionFor('STAGNANT_STOCK'), $text);
            }
            $expiry = $this->db->query("SELECT COUNT(*) AS lots, COALESCE(SUM(value_balance),0) AS value_total FROM (SELECT qty_balance * unit_cost AS value_balance FROM inv_material_fifo_lot WHERE status='OPEN' AND qty_balance>0.0001 AND expiry_date BETWEEN ? AND DATE_ADD(?,INTERVAL 7 DAY) UNION ALL SELECT qty_balance * unit_cost AS value_balance FROM inv_component_lot WHERE status='OPEN' AND qty_balance>0.0001 AND expiry_date BETWEEN ? AND DATE_ADD(?,INTERVAL 7 DAY)) expiring_lots", [$date, $date, $date, $date])->row_array();
            if (isset($due['NEAR_EXPIRY']) && (int)($expiry['lots'] ?? 0) > 0) {
                $text = "Stok lot mendekati kedaluwarsa (7 hari)\n" . (int)$expiry['lots'] . ' lot; nilai tercatat sekitar Rp ' . number_format((float)$expiry['value_total'], 0, ',', '.') . "\n" . site_url('inventory/stock/health');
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
                $text = "Mismatch saldo stok dan lot\nBahan baku: " . (int)($material['mismatch_rows'] ?? 0) . ' profil (' . number_format((float)($material['absolute_gap'] ?? 0), 2, ',', '.') . ' qty)\nComponent: ' . (int)($component['mismatch_rows'] ?? 0) . ' profil (' . number_format((float)($component['absolute_gap'] ?? 0), 2, ',', '.') . ' qty)\nPeriksa rekonsiliasi sebelum melakukan repair.\n' . $url;
                $queued += $this->enqueue_report($channel, 'INVENTORY_MISMATCH', $dateId, $revisionFor('INVENTORY_MISMATCH'), $text);
            }
        }

        if (isset($due['STOCK_ADJUSTMENT_POSTED']) && $this->db->table_exists('inv_stock_adjustment')) {
            $row = $this->db->query("SELECT COUNT(*) AS count_rows FROM inv_stock_adjustment WHERE status='POSTED' AND posted_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->row_array();
            if ((int)($row['count_rows'] ?? 0) > 0) {
                $text = "Adjustment stok diposting 24 jam terakhir\n" . (int)$row['count_rows'] . " dokumen. Tinjau audit sebelum tindak lanjut.\n" . site_url('inventory/stock/adjustment');
                $queued += $this->enqueue_report($channel, 'STOCK_ADJUSTMENT_POSTED', $dateId, $revisionFor('STOCK_ADJUSTMENT_POSTED'), $text);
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
        $from = $now->modify('-1 day')->format('Y-m-d');
        $checkinInterval=max(5,(int)($notificationRules['ATTENDANCE_MISSING_CHECKIN']['interval_minutes'] ?? 30))*60;
        $checkoutInterval=max(5,(int)($notificationRules['ATTENDANCE_MISSING_CHECKOUT']['interval_minutes'] ?? 30))*60;
        $rows = $this->db->query("SELECT ss.employee_id, ss.schedule_date, ss.shift_id, s.shift_name, s.start_time, s.end_time, s.is_overnight, s.grace_late_minute, e.employee_name, e.division_id, d.division_name, ad.checkin_at, ad.checkout_at FROM att_shift_schedule ss JOIN att_shift s ON s.id=ss.shift_id AND s.is_active=1 JOIN org_employee e ON e.id=ss.employee_id AND e.is_active=1 AND e.employment_status<>'RESIGNED' LEFT JOIN org_division d ON d.id=e.division_id LEFT JOIN att_daily ad ON ad.employee_id=ss.employee_id AND ad.attendance_date=ss.schedule_date WHERE ss.schedule_date BETWEEN ? AND ? ORDER BY ss.schedule_date, s.start_time, e.employee_name", [$from, $date])->result_array();
        $missingIn = $missingOut = [];
        foreach ($rows as $row) {
            $shiftDate = new DateTimeImmutable($row['schedule_date'] . ' ' . $row['start_time'], $now->getTimezone());
            $endDate = new DateTimeImmutable($row['schedule_date'] . ' ' . $row['end_time'], $now->getTimezone());
            if ((int)$row['is_overnight'] === 1 || $endDate <= $shiftDate) $endDate = $endDate->modify('+1 day');
            $deadline = $shiftDate->modify('+' . max(0, (int)$row['grace_late_minute']) . ' minutes');
            $base = $row['schedule_date'] . '|shift:' . (int)$row['shift_id'] . '|division:' . (int)$row['division_id'];
            if (empty($row['checkin_at']) && $now >= $deadline && $now <= $endDate) {
                $bucket = max(0, (int)floor(($now->getTimestamp() - $deadline->getTimestamp()) / $checkinInterval));
                $key = $base . '|bucket:' . $bucket;
                $missingIn[$key]['date'] = $row['schedule_date'];
                $missingIn[$key]['shift'] = $row['shift_name'];
                $missingIn[$key]['division'] = $row['division_name'] ?: 'Tanpa divisi';
                $missingIn[$key]['shift_id'] = (int)$row['shift_id'];
                $missingIn[$key]['names'][] = $row['employee_name'];
            }
            if (empty($row['checkout_at']) && $now >= $endDate) {
                $bucket=max(0,(int)floor(($now->getTimestamp()-$endDate->getTimestamp())/$checkoutInterval));
                $key = $base . '|bucket:' . $bucket;
                $missingOut[$key]['date'] = $row['schedule_date'];
                $missingOut[$key]['shift'] = $row['shift_name'];
                $missingOut[$key]['division'] = $row['division_name'] ?: 'Tanpa divisi';
                $missingOut[$key]['shift_id'] = (int)$row['shift_id'];
                $missingOut[$key]['names'][] = $row['employee_name'];
            }
        }
        $queued = 0;
        foreach ($missingIn as $key => $group) {
            $names = array_slice(array_unique($group['names']), 0, 35);
            $text = "Belum absen masuk setelah batas toleransi\nTanggal: {$group['date']} | Shift: {$group['shift']} | Divisi: {$group['division']}\nPegawai: " . implode(', ', $names) . (count($group['names']) > 35 ? ' dan lainnya' : '') . "\nDiingatkan tiap " . max(5,(int)($notificationRules['ATTENDANCE_MISSING_CHECKIN']['interval_minutes'] ?? 30)) . " menit sampai jadwal pulang.\n" . site_url('attendance/daily');
            $queued += $this->enqueue_report($channel, 'ATTENDANCE_MISSING_CHECKIN', $group['shift_id'], $key, $text);
        }
        foreach ($missingOut as $key => $group) {
            $text = "Belum absen pulang pada jadwal pulang\nTanggal: {$group['date']} | Shift: {$group['shift']} | Divisi: {$group['division']}\nPegawai: " . implode(', ', array_slice(array_unique($group['names']), 0, 35)) . (count($group['names']) > 35 ? ' dan lainnya' : '') . "\nDiingatkan tiap " . max(5,(int)($notificationRules['ATTENDANCE_MISSING_CHECKOUT']['interval_minutes'] ?? 30)) . " menit sampai tercatat.\n" . site_url('attendance/daily');
            $queued += $this->enqueue_report($channel, 'ATTENDANCE_MISSING_CHECKOUT', $group['shift_id'], $key, $text);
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
            $pending=$this->db->query("SELECT COUNT(*) AS total,COALESCE(MAX(id),0) AS last_id FROM att_pending_request WHERE status='PENDING'")->row_array();
            if ((int)($pending['total'] ?? 0)>0) {
                $stamp=$mode==='REALTIME' ? $now->format('Y-m-d').'|state:'.(int)$pending['total'].'|last:'.(int)$pending['last_id'] : $now->format('Y-m-d H:i');
                $message="Pengajuan absensi menunggu verifikasi\n".(int)$pending['total']." pengajuan masih PENDING. Buka menu pengajuan absensi untuk memeriksa detail.\n".site_url('attendance/pending-requests');
                $queued+=$this->enqueue_report($channel,$event,(int)$now->format('Ymd'),$stamp,$message);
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

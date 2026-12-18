<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH.'libraries/Finance_mutation_policy.php';
require_once APPPATH.'libraries/Finance_settlement_control.php';

class Finance_mutation_reconciliation_model extends CI_Model
{
    private const RECON = 'fin_mutation_reconciliation';
    private const SOURCE = 'fin_mutation_reconciliation_source';

    public function dashboard(array $filters): array
    {
        $accounts = $this->db->order_by('account_name')->get('fin_company_account')->result_array();
        $where = ['m.mutation_date >= ?', 'm.mutation_date <= ?'];
        $args = [$filters['from'], $filters['to']];
        foreach (['account_id'=>'m.account_id','direction'=>'m.mutation_type','module'=>'m.ref_module'] as $key=>$column) {
            if (!empty($filters[$key])) { $where[] = "$column = ?"; $args[] = $filters[$key]; }
        }
        if ($filters['q'] !== '') {
            $where[] = "(m.mutation_no LIKE ? OR m.ref_no LIKE ? OR m.notes LIKE ? OR a.account_name LIKE ?)";
            $term = '%'.$filters['q'].'%'; array_push($args,$term,$term,$term,$term);
        }
        if ($filters['status'] !== '') { $where[] = "COALESCE(r.status,'UNCHECKED') = ?"; $args[] = $filters['status']; }
        $join = ' FROM fin_account_mutation_log m JOIN fin_company_account a ON a.id=m.account_id LEFT JOIN '.self::SOURCE.' s ON s.mutation_id=m.id LEFT JOIN '.self::RECON.' r ON r.id=s.reconciliation_id WHERE '.implode(' AND ',$where);
        $summary = $this->db->query("SELECT COUNT(*) total, COALESCE(SUM(IF(m.mutation_type='IN',m.amount,0)),0) total_in, COALESCE(SUM(IF(m.mutation_type='OUT',m.amount,0)),0) total_out, SUM(r.status IN ('MATCHED','OPEN','POSTED')) checked, SUM(r.status='POSTED') posted".$join,$args)->row_array();
        // Each saved group has one representative in the filtered result; its full membership is loaded separately.
        $keys = "SELECT MAX(m.id) representative, COALESCE(r.id,0) recon_id, COUNT(*) matching_count".$join." GROUP BY COALESCE(r.id,0), IF(r.id IS NULL,m.id,0)";
        $open = $this->db->query('SELECT COUNT(*) n, COALESCE(SUM(ABS(r.difference_amount)),0) amount FROM ('.$keys.') k JOIN '.self::RECON." r ON r.id=k.recon_id WHERE r.status='OPEN'",$args)->row_array();
        $summary['open_count']=(int)$open['n']; $summary['open_amount']=(float)$open['amount'];
        $total = (int)$this->db->query('SELECT COUNT(*) n FROM ('.$keys.') t',$args)->row()->n;
        $pages = max(1,(int)ceil($total/$filters['limit']));
        $page = min($pages,$filters['page']);
        $offset = ($page-1)*$filters['limit'];
        $selected = $this->db->query($keys.' ORDER BY representative DESC LIMIT '.$filters['limit'].' OFFSET '.$offset,$args)->result_array();
        $rows = [];
        foreach ($selected as $key) {
            $id = (int)$key['recon_id'];
            $recon = $id ? $this->db->get_where(self::RECON,['id'=>$id])->row_array() : [];
            $members = $this->members($id, (int)$key['representative']);
            $first = $members[0];
            $expected = round(array_sum(array_column($members,'amount')),2);
            $readonly = false;
            foreach ($members as $m) if (!$this->eligible($m)) $readonly = true;
            $reversed = false;
            if (($recon['status']??'')==='POSTED') {
                $ids = array_filter([(int)$recon['mutation_id'],(int)$recon['counter_mutation_id']]);
                if ($ids) $reversed = $this->db->where_in('reversal_of_mutation_id',$ids)->count_all_results('fin_account_mutation_log') > 0;
            }
            $rows[] = ['id'=>$id,'members'=>$members,'matching_count'=>(int)$key['matching_count'],'account_id'=>(int)$first['account_id'],'account_name'=>$first['account_name'],'direction'=>$first['mutation_type'],'expected'=>$expected,'actual'=>$recon['actual_amount']??null,'difference'=>$recon['difference_amount']??null,'status'=>$recon['status']??'UNCHECKED','readonly'=>$readonly,'reversed'=>$reversed,'stale'=>$id && abs($expected-(float)$recon['expected_amount'])>=.005,'recon'=>$recon];
        }
        $modules = $this->db->distinct()->select('ref_module')->where('ref_module IS NOT NULL',null,false)->order_by('ref_module')->get('fin_account_mutation_log')->result_array();
        return compact('accounts','summary','rows','modules','total','page','pages');
    }

    private function members(int $group, int $single=0): array
    {
        $sql = "SELECT m.*, a.account_name, EXISTS(SELECT 1 FROM fin_account_mutation_log v WHERE v.reversal_of_mutation_id=m.id) reversed FROM fin_account_mutation_log m JOIN fin_company_account a ON a.id=m.account_id";
        return $group ? $this->db->query($sql.' JOIN '.self::SOURCE.' s ON s.mutation_id=m.id WHERE s.reconciliation_id=? ORDER BY m.mutation_date,m.id',[$group])->result_array() : $this->db->query($sql.' WHERE m.id=?',[$single])->result_array();
    }

    private function eligible(array $m): bool
    {
        return empty($m['reversed']) && empty($m['reversal_of_mutation_id']) && $m['ref_table']!==self::RECON;
    }

    public function save(array $p, int $actor): array
    {
        $id = (int)($p['id']??0);
        $operation = (string)($p['operation']??'save');
        if (!in_array($operation,['save','group','post','ungroup'],true) || $actor<=0) return ['ok'=>false,'message'=>'Aksi tidak valid.'];
        $ids = array_values(array_unique(array_filter(array_map('intval',(array)($p['source_ids']??[])),static fn($v)=>$v>0)));
        if ($id) $ids = array_map('intval',array_column($this->members($id),'id'));
        if (!$ids || count($ids)>500) return ['ok'=>false,'message'=>'Pilih 1 sampai 500 mutasi.'];
        sort($ids,SORT_NUMERIC);
        $debug=$this->db->db_debug; $this->db->db_debug=false;
        if (!$this->db->trans_begin()) { $this->db->db_debug=$debug; return ['ok'=>false,'message'=>'Transaksi tidak dapat dimulai.']; }
        try {
            $placeholders = implode(',',array_fill(0,count($ids),'?'));
            $locked = $this->db->query('SELECT * FROM fin_account_mutation_log WHERE id IN ('.$placeholders.') ORDER BY id FOR UPDATE',$ids)->result_array();
            if (count($locked)!==count($ids)) throw new RuntimeException('Mutasi sumber tidak lengkap.');
            $existing = $id ? $this->db->query('SELECT * FROM '.self::RECON.' WHERE id=? FOR UPDATE',[$id])->row_array() : null;
            if ($id && !$existing) throw new RuntimeException('Kelompok tidak ditemukan.');
            if (($existing['status']??'')==='POSTED') throw new RuntimeException('Sudah diposting; tidak dapat diubah atau diposting ulang.');
            $links = $this->db->query('SELECT * FROM '.self::SOURCE.' WHERE mutation_id IN ('.$placeholders.') FOR UPDATE',$ids)->result_array();
            if (($id && count($links)!==count($ids)) || (!$id && $links)) throw new RuntimeException('Mutasi sudah tergabung dalam rekonsiliasi lain. Muat ulang.');
            foreach ($links as $link) if ((int)$link['reconciliation_id']!==$id) throw new RuntimeException('Keanggotaan berubah. Muat ulang.');
            if ($operation==='ungroup') {
                if (!$id) throw new RuntimeException('Kelompok tidak ditemukan.');
                $this->db->where('reconciliation_id',$id)->delete(self::SOURCE);
                $this->audit('MUTATION_RECON_RESET',$id,$existing,['source_ids'=>$ids],$actor);
                $this->db->where('id',$id)->delete(self::RECON);
            } else {
                $accountId = (int)$locked[0]['account_id']; $direction = $locked[0]['mutation_type'];
                $expected = 0; $lastDate = '';
                foreach ($locked as $m) {
                    $m['reversed'] = $this->db->where('reversal_of_mutation_id',(int)$m['id'])->count_all_results('fin_account_mutation_log')>0;
                    if (!$this->eligible($m) || (int)$m['account_id']!==$accountId || $m['mutation_type']!==$direction) throw new RuntimeException('Pilih mutasi efektif dengan rekening dan arah yang sama.');
                    $expected += (float)$m['amount']; $lastDate=max($lastDate,$m['mutation_date']);
                }
                $expected = round($expected,2);
                if (!isset($p['expected']) || !is_numeric($p['expected']) || abs((float)$p['expected']-$expected)>=.005) throw new RuntimeException('Nominal sumber berubah. Muat ulang sebelum menyimpan.');
                $actual = $operation==='group' ? null : ($p['actual']??null);
                if ($operation!=='group' && (!is_scalar($actual)||!preg_match('/^\d{1,13}(\.\d{1,2})?$/D',(string)$actual))) throw new RuntimeException('Masukkan nominal riil positif atau nol, maksimal dua desimal.');
                $actual = $actual===null?null:round((float)$actual,2);
                $difference = $actual===null?null:round(($actual-$expected)*($direction==='IN'?1:-1),2);
                $date = (string)($p['posting_date']??date('Y-m-d'));
                $parsed = DateTime::createFromFormat('!Y-m-d',$date);
                if (!$parsed || $parsed->format('Y-m-d')!==$date || $date<$lastDate || $date>date('Y-m-d')) throw new RuntimeException('Tanggal posting harus antara tanggal mutasi terakhir dan hari ini.');
                $type = (string)($p['resolution_type']??'NONE');
                if (!in_array($type,['NONE','IN','OUT','TRANSFER'],true)) throw new RuntimeException('Tindakan tidak valid.');
                if (!$difference) $type='NONE';
                $category=(string)($p['report_category']??'');
                if (in_array($type,['IN','OUT'],true) && !Finance_mutation_policy::valid($category,$type)) throw new RuntimeException('Kategori laporan tidak sesuai tindakan.');
                $data = ['account_id'=>$accountId,'direction'=>$direction,'expected_amount'=>$expected,'actual_amount'=>$actual,'difference_amount'=>$difference,'posting_date'=>$date,'status'=>$actual===null?'UNCHECKED':($difference==0?'MATCHED':'OPEN'),'resolution_type'=>$type,'report_category'=>$type==='TRANSFER'||$type==='NONE'?null:$category,'counter_account_id'=>$type==='TRANSFER'?(int)($p['counter_account_id']??0):null,'settlement_control_id'=>in_array($type,['IN','OUT'],true)?((int)($p['settlement_control_id']??0)?:null):null,'settlement_charge_id'=>in_array($type,['IN','OUT'],true)?((int)($p['settlement_charge_id']??0)?:null):null,'notes'=>mb_substr(trim((string)($p['notes']??'')),0,255),'updated_by'=>$actor];
                if (!$id) {
                    $this->db->insert(self::RECON,$data+['created_by'=>$actor]); $id=(int)$this->db->insert_id();
                    foreach ($locked as $m) $this->db->insert(self::SOURCE,['mutation_id'=>$m['id'],'reconciliation_id'=>$id,'amount_snapshot'=>$m['amount']]);
                } else $this->db->where('id',$id)->update(self::RECON,$data);
                if ($operation==='post') $data=$this->post($id,$data,$actor);
                $this->audit($operation==='post'?'MUTATION_RECON_POST':'MUTATION_RECON_SAVE',$id,$existing,$data+['source_ids'=>$ids],$actor);
            }
            if (!$this->db->trans_status() || !$this->db->trans_commit()) throw new RuntimeException('Perubahan gagal disimpan.');
            return ['ok'=>true,'id'=>$id,'line'=>$data??null,'message'=>$operation==='post'?'Selisih berhasil diposting.':'Hasil screening tersimpan.'];
        } catch (Throwable $e) {
            $this->db->trans_rollback(); log_message('error','Mutation recon: '.$e->getMessage());
            return ['ok'=>false,'message'=>$e->getMessage()];
        } finally { $this->db->db_debug=$debug; }
    }

    private function post(int $id,array $data,int $actor): array
    {
        $diff = (float)$data['difference_amount']; $type=$data['resolution_type'];
        $direction=$diff>0?'IN':'OUT'; $amount=abs($diff); $accountId=$data['account_id'];
        if (!$amount || ($type!=='TRANSFER' && $type!==$direction) || !$data['notes']) throw new RuntimeException('Pilih tindakan sesuai arah selisih dan isi alasan.');
        Finance_mutation_policy::assert_open_period($this->db,$data['posting_date']);
        $counter=(int)$data['counter_account_id'];
        $accountIds=[$accountId];
        if ($type==='TRANSFER') {
            if ($counter<=0 || $counter===$accountId) throw new RuntimeException('Pilih rekening lawan berbeda.');
            $accountIds[]=$counter;
        }
        sort($accountIds,SORT_NUMERIC); $accounts=[];
        foreach ($accountIds as $aid) {
            $accounts[$aid]=$this->db->query('SELECT * FROM fin_company_account WHERE id=? AND is_active=1 FOR UPDATE',[$aid])->row_array();
            if (!$accounts[$aid]) throw new RuntimeException('Rekening tidak aktif.');
        }
        if ($type==='TRANSFER' && $accounts[$accountId]['currency_code']!==$accounts[$counter]['currency_code']) throw new RuntimeException('Mata uang rekening berbeda.');
        if ($type!=='TRANSFER') {
            if (!Finance_mutation_policy::valid((string)$data['report_category'],$direction)) throw new RuntimeException('Pilih kategori laporan sesuai arah mutasi.');
            Finance_settlement_control::assert_post($this->db,(int)$data['settlement_control_id'],$data['report_category'],$accountId,$data['posting_date'],'FINANCE_RECON',0,(int)$data['settlement_charge_id'],$amount,$direction);
        }
        $legs=[$accountId=>$direction]; if ($type==='TRANSFER') $legs[$counter]=$direction==='IN'?'OUT':'IN';
        $mutations=[];
        foreach ($legs as $aid=>$dir) {
            $before=(float)$accounts[$aid]['current_balance']; $after=round($before+($dir==='IN'?$amount:-$amount),2);
            if ($dir==='OUT' && $after<0) throw new RuntimeException('Saldo rekening sumber tidak cukup.');
            $this->db->where('id',$aid)->update('fin_company_account',['current_balance'=>$after]);
            $this->db->insert('fin_account_mutation_log',['mutation_no'=>'MRMUT-'.$id.'-'.$dir,'mutation_date'=>$data['posting_date'],'account_id'=>$aid,'mutation_type'=>$dir,'amount'=>$amount,'balance_before'=>$before,'balance_after'=>$after,'ref_module'=>$type==='TRANSFER'?'FINANCE_TRANSFER':'FINANCE_RECON','ref_table'=>self::RECON,'ref_id'=>$id,'ref_no'=>'REK-MUT-'.$id,'report_category'=>$type==='TRANSFER'?null:$data['report_category'],'settlement_control_id'=>$data['settlement_control_id'],'settlement_charge_id'=>$data['settlement_charge_id'],'notes'=>$data['notes'],'created_by'=>$actor]);
            $mutations[$aid]=(int)$this->db->insert_id();
        }
        $posted=['status'=>'POSTED','mutation_id'=>$mutations[$accountId],'counter_mutation_id'=>$mutations[$counter]??null,'posted_by'=>$actor,'posted_at'=>date('Y-m-d H:i:s')];
        $this->db->where('id',$id)->update(self::RECON,$posted);
        return array_merge($data,$posted);
    }

    private function audit(string $action,int $id,?array $before,array $after,int $actor): void
    {
        $this->db->insert('aud_transaction_log',['module_code'=>'FINANCE','action_code'=>$action,'entity_table'=>self::RECON,'entity_id'=>$id,'actor_user_id'=>$actor,'before_payload'=>json_encode($before,JSON_THROW_ON_ERROR),'after_payload'=>json_encode($after,JSON_THROW_ON_ERROR)]);
    }
}

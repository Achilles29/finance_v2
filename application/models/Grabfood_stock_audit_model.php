<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Grabfood_stock_audit_model extends CI_Model
{
    public function stores(): array
    {
        return $this->db->select('o.id outlet_id,o.outlet_code,o.outlet_name,o.is_active outlet_active,s.id store_id,s.merchant_id,s.store_label,s.is_active audit_active')
            ->from('pos_outlet o')->join('pos_grabfood_store s','s.outlet_id=o.id','left')
            ->order_by('o.outlet_name','ASC')->get()->result_array();
    }

    public function save_store(int $outletId,string $merchantId,string $label): array
    {
        $outlet=$this->db->select('id,outlet_name')->from('pos_outlet')->where('id',$outletId)->where('is_active',1)->limit(1)->get()->row_array();
        $merchantId=trim($merchantId); $label=trim($label);
        if(!$outlet) return ['ok'=>false,'message'=>'Outlet aktif tidak ditemukan.'];
        if($merchantId===''||strlen($merchantId)>100) return ['ok'=>false,'message'=>'Merchant ID Grab wajib diisi (maksimal 100 karakter).'];
        if($label==='') $label=(string)$outlet['outlet_name'];
        if(strlen($label)>150) return ['ok'=>false,'message'=>'Nama toko Grab maksimal 150 karakter.'];
        $existing=$this->db->select('id')->from('pos_grabfood_store')->where('outlet_id',$outletId)->limit(1)->get()->row_array();
        $payload=['merchant_id'=>$merchantId,'store_label'=>$label,'is_active'=>1];
        try{
            if($existing){$storeId=(int)$existing['id'];$this->db->where('id',$storeId)->update('pos_grabfood_store',$payload);}
            else{$payload['outlet_id']=$outletId;$this->db->insert('pos_grabfood_store',$payload);$storeId=(int)$this->db->insert_id();}
            return ['ok'=>true,'store_id'=>$storeId,'message'=>'Pengaturan outlet GrabFood tersimpan.'];
        }catch(Throwable $error){return ['ok'=>false,'message'=>'Merchant ID tersebut sudah dipakai outlet lain atau gagal disimpan.'];}
    }

    public function save_mapping(int $storeId,int $productId,string $grabItemId,string $grabItemName): array
    {
        $grabItemId=trim($grabItemId); $grabItemName=trim($grabItemName);
        if(!$this->db->where('id',$storeId)->where('is_active',1)->count_all_results('pos_grabfood_store')) return ['ok'=>false,'message'=>'Merchant GrabFood tidak ditemukan atau nonaktif.'];
        if(!$this->db->where('id',$productId)->where('is_active',1)->count_all_results('mst_product')) return ['ok'=>false,'message'=>'Pilih produk POS yang aktif.'];
        if($grabItemId===''||strlen($grabItemId)>120||$grabItemName===''||strlen($grabItemName)>180) return ['ok'=>false,'message'=>'Grab Item ID dan nama item wajib diisi sesuai batas karakter.'];
        $existing=$this->db->select('product_id')->from('pos_grabfood_product_map')->where('store_id',$storeId)->where('grab_item_id',$grabItemId)->where('is_active',1)->limit(1)->get()->row_array();
        if($existing&&(int)$existing['product_id']!==$productId)return ['ok'=>false,'message'=>'Item ID Grab sudah dipetakan ke produk lain. Nonaktifkan mapping lama terlebih dahulu agar perubahan tetap teraudit.'];
        $ok=$this->db->query("INSERT INTO pos_grabfood_product_map (store_id,product_id,grab_item_id,grab_item_name,is_active) VALUES (?,?,?,?,1)
            ON DUPLICATE KEY UPDATE product_id=VALUES(product_id),grab_item_name=VALUES(grab_item_name),is_active=1",[$storeId,$productId,$grabItemId,$grabItemName]);
        return $ok?['ok'=>true,'message'=>'Pemetaan item GrabFood tersimpan.']:['ok'=>false,'message'=>'Gagal menyimpan pemetaan. Periksa apakah item ID sudah digunakan.'];
    }

    public function deactivate_mapping(int $mapId): bool
    {
        if($mapId<=0||!$this->db->where('id',$mapId)->count_all_results('pos_grabfood_product_map'))return false;
        $this->db->where('id',$mapId)->update('pos_grabfood_product_map',['is_active'=>0]);
        return $this->db->affected_rows()>=0;
    }

    public function products(int $storeId): array
    {
        return $this->db->select('p.id product_id,p.product_code,p.product_name,m.id mapping_id,m.grab_item_id,m.grab_item_name,m.is_active mapping_active')
            ->from('mst_product p')->join('pos_grabfood_product_map m','m.product_id=p.id AND m.store_id='.(int)$storeId,'left',false)
            ->where('p.is_active',1)->order_by('p.product_name','ASC')->get()->result_array();
    }

    public function latest_check(int $storeId): ?array
    {
        return $this->db->select('*')->from('pos_grabfood_stock_check')->where('store_id',$storeId)->order_by('id','DESC')->limit(1)->get()->row_array() ?: null;
    }

    public function latest_lines(int $checkId): array
    {
        if($checkId<=0) return [];
        return $this->db->select('l.*,p.product_code,p.product_name')->from('pos_grabfood_stock_check_line l')
            ->join('pos_grabfood_product_map m','m.id=l.mapping_id','left')->join('mst_product p','p.id=m.product_id','left')
            ->where('l.check_id',$checkId)->order_by("FIELD(l.result_status,'MISMATCH','UNMAPPED','UNKNOWN','MATCH')",'',false)
            ->order_by('l.grab_item_name','ASC')->get()->result_array();
    }

    public function import_snapshot(int $storeId,string $csv,int $userId): array
    {
        if(strlen($csv)>1024*1024) return ['ok'=>false,'message'=>'Snapshot maksimal 1 MB.'];
        if(!$this->db->table_exists('pos_grabfood_store')) return ['ok'=>false,'message'=>'Migrasi audit GrabFood belum dijalankan.'];
        $store=$this->db->select('id,outlet_id')->from('pos_grabfood_store')->where('id',$storeId)->where('is_active',1)->limit(1)->get()->row_array();
        if(!$store) return ['ok'=>false,'message'=>'Pilih merchant GrabFood yang aktif.'];
        $parsed=$this->parse_csv($csv);
        if(empty($parsed['ok'])) return $parsed;
        $rows=$parsed['rows'];
        if(!$rows||count($rows)>3000) return ['ok'=>false,'message'=>'Snapshot harus berisi 1 sampai 3.000 baris.'];
        $maps=$this->db->select('m.id,m.grab_item_id,m.grab_item_name,m.product_id,p.product_name,c.availability_status,c.estimated_available_qty,c.is_dirty,c.computed_at')
            ->from('pos_grabfood_product_map m')->join('mst_product p','p.id=m.product_id','inner')
            ->join('pos_grabfood_store s','s.id=m.store_id','inner')->join('pos_product_availability_cache c','c.outlet_id=s.outlet_id AND c.product_id=m.product_id','left',false)
            ->where('m.store_id',$storeId)->where('m.is_active',1)->get()->result_array();
        $mapByRemote=[]; foreach($maps as $map)$mapByRemote[(string)$map['grab_item_id']]=$map;
        $previous=$this->latest_check($storeId); $previousStatuses=[];
        if($previous){foreach($this->db->select('grab_item_id,result_status')->from('pos_grabfood_stock_check_line')->where('check_id',(int)$previous['id'])->get()->result_array() as $old)$previousStatuses[(string)$old['grab_item_id']]=(string)$old['result_status'];}
        $prepared=[]; $mismatchCount=0; $unmappedCount=0; $newMismatchCount=0;
        foreach($rows as $row){
            $remoteId=$row['id']; if(isset($prepared[$remoteId]))return ['ok'=>false,'message'=>'Grab Item ID duplikat pada snapshot: '.$remoteId];
            $map=$mapByRemote[$remoteId]??null; $grabStatus=$row['status']; $systemStatus='UNKNOWN';$qty=null;$result='UNMAPPED';
            if($map){
                $fresh=!empty($map['computed_at'])&&strtotime((string)$map['computed_at'])>=time()-900&&!(int)$map['is_dirty'];
                $cacheStatus=strtoupper((string)($map['availability_status']??''));
                if($fresh&&in_array($cacheStatus,['AVAILABLE','LIMITED','OUT','HIDDEN'],true)){
                    $systemStatus=in_array($cacheStatus,['OUT','HIDDEN'],true)?'OUT_OF_STOCK':'AVAILABLE';$qty=(float)$map['estimated_available_qty'];
                    $result=$grabStatus==='UNKNOWN'?'UNKNOWN':($grabStatus===$systemStatus?'MATCH':'MISMATCH');
                }else $result='UNKNOWN';
            }
            if($result==='MISMATCH'){$mismatchCount++;if(($previousStatuses[$remoteId]??'')!=='MISMATCH')$newMismatchCount++;}
            if($result==='UNMAPPED')$unmappedCount++;
            $prepared[$remoteId]=['mapping_id'=>$map?(int)$map['id']:null,'grab_item_id'=>$remoteId,'grab_item_name'=>$row['name']?:($map['grab_item_name']??$remoteId),'grab_status'=>$grabStatus,'system_status'=>$systemStatus,'expected_qty'=>$qty,'result_status'=>$result,'is_new_mismatch'=>$result==='MISMATCH'&&($previousStatuses[$remoteId]??'')!=='MISMATCH'?1:0];
        }
        $hash=hash('sha256',json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        $this->db->trans_begin();
        try{
            $this->db->insert('pos_grabfood_stock_check',['store_id'=>$storeId,'source_type'=>'MANUAL_CSV','snapshot_at'=>date('Y-m-d H:i:s'),'snapshot_hash'=>$hash,'row_count'=>count($prepared),'mismatch_count'=>$mismatchCount,'unmapped_count'=>$unmappedCount,'imported_by_user_id'=>$userId?:null]);
            $checkId=(int)$this->db->insert_id();
            foreach($prepared as $line){$line['check_id']=$checkId;$this->db->insert('pos_grabfood_stock_check_line',$line);}
            if(!$this->db->trans_status()||!$this->db->trans_commit())throw new RuntimeException('Database menolak snapshot.');
            return ['ok'=>true,'check_id'=>$checkId,'row_count'=>count($prepared),'mismatch_count'=>$mismatchCount,'unmapped_count'=>$unmappedCount,'new_mismatch_count'=>$newMismatchCount,'message'=>'Snapshot berhasil diperiksa.'];
        }catch(Throwable $e){$this->db->trans_rollback();return ['ok'=>false,'message'=>'Snapshot gagal disimpan: '.$e->getMessage()];}
    }

    private function parse_csv(string $csv): array
    {
        $stream=fopen('php://temp','r+');fwrite($stream,$csv);rewind($stream);$rows=[];$line=0;$header=null;
        while(($cols=fgetcsv($stream,4096,','))!==false){$line++;if(count($cols)===1&&trim((string)$cols[0])==='')continue;$cols=array_map(static fn($v):string=>trim((string)$v),$cols);
            if($line===1&&strtolower(ltrim($cols[0],"\xEF\xBB\xBF"))==='grab_item_id'){$header=array_map('strtolower',$cols);continue;}
            if($header){$assoc=array_combine($header,array_pad(array_slice($cols,0,count($header)),count($header),''));$id=trim((string)($assoc['grab_item_id']??''));$status=$this->normalize_status((string)($assoc['status']??''));$name=trim((string)($assoc['grab_item_name']??$assoc['name']??''));}
            else{$id=trim((string)($cols[0]??''));$status=$this->normalize_status((string)($cols[1]??''));$name=trim((string)($cols[2]??''));}
            if($id===''||strlen($id)>120||$status==='')return ['ok'=>false,'message'=>'Format CSV baris '.$line.' tidak valid. Gunakan grab_item_id,status,grab_item_name; status: AVAILABLE, OUT_OF_STOCK, UNKNOWN.'];
            $rows[]=['id'=>$id,'status'=>$status,'name'=>mb_substr($name,0,180,'UTF-8')];
        }
        fclose($stream);return ['ok'=>true,'rows'=>$rows];
    }

    private function normalize_status(string $status): string
    {
        $status=strtoupper(trim(str_replace([' ','-'],'_',$status)));
        if(in_array($status,['AVAILABLE','IN_STOCK','ACTIVE','ENABLED','PURCHASABLE'],true))return 'AVAILABLE';
        if(in_array($status,['OUT','OUT_OF_STOCK','SOLD_OUT','UNAVAILABLE','HIDDEN','DISABLED'],true))return 'OUT_OF_STOCK';
        return in_array($status,['UNKNOWN','N/A','NA'],true)?'UNKNOWN':'';
    }
}

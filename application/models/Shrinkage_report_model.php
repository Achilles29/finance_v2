<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH.'libraries/Shrinkage_policy.php';
require_once APPPATH.'libraries/Shrinkage_lot_reporting.php';

class Shrinkage_report_model extends CI_Model
{
    use Shrinkage_lot_reporting;
    private function rows(string $sql,array $params=[]): array
    {
        $q=$this->db->query($sql,$params);
        if (!$q) throw new RuntimeException('Data penyusutan belum dapat dibaca.');
        return $q->result_array();
    }

    public function filters(array $input,?int $scope): array
    {
        foreach (['from','to','domain','group','division','location','q','size','page','detail','detail_page'] as $key) {
            if (isset($input[$key]) && !is_scalar($input[$key])) throw new InvalidArgumentException('Format filter tidak valid.');
        }
        $f=['from'=>(string)($input['from']??date('Y-m-01')),'to'=>(string)($input['to']??date('Y-m-d'))];
        foreach (['from','to'] as $key) {
            $date=DateTimeImmutable::createFromFormat('!Y-m-d',$f[$key]);
            if (!$date || $date->format('Y-m-d')!==$f[$key]) throw new InvalidArgumentException('Tanggal tidak valid.');
        }
        $days=(strtotime($f['to'])-strtotime($f['from']))/86400;
        if ($days<0 || $days>365) throw new InvalidArgumentException('Pilih rentang maksimal 366 hari, dengan tanggal akhir tidak mendahului awal.');
        $f['domain']=($input['domain']??'MATERIAL')==='COMPONENT'?'COMPONENT':'MATERIAL';
        $f['group']='lot';
        $f['division']=$scope??max(0,(int)($input['division']??0));
        $f['location']=in_array($input['location']??'',['REGULAR','EVENT'],true)?$input['location']:'';
        $f['q']=mb_substr(trim((string)($input['q']??'')),0,100);
        $size=(int)($input['size']??30);
        $f['size']=in_array($size,[15,30,60],true)?$size:30;
        $f['page']=max(1,(int)($input['page']??1));
        $f['detail']=preg_match('/^[a-f0-9]{64}$/D',(string)($input['detail']??''))?$input['detail']:'';
        $f['detail_page']=max(1,min(100000,(int)($input['detail_page']??1)));
        return $f;
    }

    public function divisions(?int $scope): array
    {
        return $this->rows('SELECT id,name FROM mst_operational_division'.($scope!==null?' WHERE id=?':'').' ORDER BY name',$scope!==null?[$scope]:[]);
    }

    private function source(array $f): array
    {
        // A reversal retains its own posting date, but belongs to the parent's category.
        if ($f['domain']==='MATERIAL') {
            $sql="SELECT m.id,m.movement_date,m.movement_no,m.division_id,m.destination_type location,
                COALESCE(m.material_id,i.material_id,-m.item_id,0) source_id,m.content_uom_id uom_id,
                COALESCE(mat.material_name,i.item_name,'Bahan belum terpetakan') name,
                COALESCE(m.profile_key,'') profile_key,COALESCE(m.profile_name,'') profile_name,COALESCE(m.profile_brand,'') profile_brand,
                COALESCE(p.movement_type,m.movement_type) movement_type,COALESCE(p.ref_table,m.ref_table,'') ref_table,
                COALESCE(p.ref_id,m.ref_id) ref_id,'' source_module,COALESCE(p.adjustment_category,m.adjustment_category,'') adjustment_category,
                m.qty_content_delta delta,m.qty_content_delta*m.unit_cost value_delta,
                (m.reversal_of_movement_id IS NOT NULL OR m.movement_type='VOID_REVERSE') is_reversal,
                ((m.reversal_of_movement_id IS NOT NULL OR m.movement_type='VOID_REVERSE') AND p.id IS NULL) unresolved,
                (COALESCE(p.qty_content_delta,m.qty_content_delta)<0) origin_out,
                (ABS(m.qty_content_delta)>0.0001 AND m.unit_cost=0) missing_cost,
                m.notes,COALESCE(d.name,'Tanpa divisi') division,COALESCE(u.code,'?') unit
                FROM inv_stock_movement_log m
                LEFT JOIN inv_stock_movement_log p ON p.id=m.reversal_of_movement_id
                LEFT JOIN mst_item i ON i.id=m.item_id LEFT JOIN mst_material mat ON mat.id=COALESCE(m.material_id,i.material_id)
                LEFT JOIN mst_operational_division d ON d.id=m.division_id LEFT JOIN mst_uom u ON u.id=m.content_uom_id
                WHERE m.movement_scope='DIVISION' AND m.division_id>0 AND m.movement_date>=? AND m.movement_date<=?";
        } else {
            $sql="SELECT m.id,m.movement_date,m.movement_no,m.division_id,m.location_type location,
                m.component_id source_id,m.uom_id,COALESCE(c.component_name,'Component belum terpetakan') name,
                '' profile_key,'' profile_name,'' profile_brand,
                COALESCE(p.movement_type,m.movement_type) movement_type,COALESCE(p.source_table,m.source_table,'') ref_table,
                COALESCE(p.source_id,m.source_id) ref_id,COALESCE(p.source_module,m.source_module,'') source_module,'' adjustment_category,
                (m.qty_in-m.qty_out) delta,IF(m.qty_in-m.qty_out<0,-ABS(m.total_cost),ABS(m.total_cost)) value_delta,
                (m.reversal_of_movement_id IS NOT NULL OR m.movement_type IN ('VOID_REVERSE','VOID_OUT')) is_reversal,
                ((m.reversal_of_movement_id IS NOT NULL OR m.movement_type IN ('VOID_REVERSE','VOID_OUT')) AND p.id IS NULL) unresolved,
                (COALESCE(p.qty_in-p.qty_out,m.qty_in-m.qty_out)<0) origin_out,
                (ABS(m.qty_in-m.qty_out)>0.0001 AND m.total_cost=0) missing_cost,
                m.notes,COALESCE(d.name,'Tanpa divisi') division,COALESCE(u.code,'?') unit
                FROM inv_component_movement_log m LEFT JOIN inv_component_movement_log p ON p.id=m.reversal_of_movement_id
                LEFT JOIN mst_component c ON c.id=m.component_id LEFT JOIN mst_operational_division d ON d.id=m.division_id
                LEFT JOIN mst_uom u ON u.id=m.uom_id WHERE m.division_id>0 AND m.movement_date>=? AND m.movement_date<=?";
        }
        $params=[$f['from'],$f['to']];
        if ($f['division']>0) {$sql.=' AND m.division_id=?';$params[]=$f['division'];}
        $location=$f['domain']==='MATERIAL'?'m.destination_type':'m.location_type';
        if ($f['location']==='EVENT') $sql.=" AND RIGHT($location,6)='_EVENT'";
        elseif ($f['location']==='REGULAR') $sql.=" AND RIGHT($location,6)<>'_EVENT'";
        $sql='SELECT * FROM ('.$sql.') scoped';
        $where=[];
        if ($f['q']!=='') {$where[]="LOCATE(?,CONCAT(name,' ',profile_name,' ',profile_brand))>0";$params[]=$f['q'];}
        // Internal notification context only; public filters never accept these keys.
        if (isset($f['_document_table'],$f['_document_id'])) {$where[]='ref_table=? AND ref_id=?';$params[]=$f['_document_table'];$params[]=(int)$f['_document_id'];}
        if ($where) $sql.=' WHERE '.implode(' AND ',$where);
        return [$sql,$params];
    }

    public function notification_snapshot(string $domain,int $id): ?array
    {
        return $this->read_lot_snapshot(fn()=>$this->notification_snapshot_rows($domain,$id));
    }

    private function notification_snapshot_rows(string $domain,int $id): ?array
    {
        if (!in_array($domain,['MATERIAL','COMPONENT'],true) || $id<1) return null;
        $table=$domain==='MATERIAL'?'inv_stock_adjustment':'inv_component_adjustment';
        $header=$this->rows("SELECT * FROM $table WHERE id=? AND status='POSTED'",[$id])[0]??null;
        if (!$header || ($domain==='MATERIAL' && $header['stock_scope']!=='DIVISION') || empty($header['division_id'])) return null;
        $f=$this->filters(['domain'=>$domain,'from'=>substr($header['adjustment_date'],0,7).'-01','to'=>$header['adjustment_date']],(int)$header['division_id']);
        return $this->lot_notification_snapshot($f,$table,$id,$header);
    }

    public function daily_notification_snapshots(string $date): array
    {
        $this->filters(['from'=>$date,'to'=>$date],null);
        return $this->read_lot_snapshot(function() use ($date) {
            $result=[];
            foreach (['MATERIAL'=>'inv_stock_adjustment','COMPONENT'=>'inv_component_adjustment'] as $domain=>$table) {
                $scope=$domain==='MATERIAL'?" AND stock_scope='DIVISION'":'';
                $documents=$this->rows("SELECT id FROM $table WHERE status='POSTED' AND division_id>0
                    AND adjustment_date=? $scope ORDER BY id",[$date]);
                $lots=[];
                foreach ($documents as $document) {
                    // The document date selects today's losses, not the lot's receipt date.
                    $snapshot=$this->notification_snapshot_rows($domain,(int)$document['id']);
                    foreach ($snapshot['rows']??[] as $row) {
                        $key=isset($row['lot_id'])?'lot:'.$row['lot_id']:'unmapped:'.$this->lot_identity($row);
                        if (!isset($lots[$key])) $lots[$key]=$row;
                        else $lots[$key]['loss']+=$row['loss'];
                    }
                }
                foreach ($lots as &$row) {
                    $row['ratio_received']=Shrinkage_policy::ratio($row['loss'],(float)($row['received']??0));
                }
                unset($row);
                $rows=array_values($lots);
                usort($rows,static fn($a,$b)=>strcmp($a['division'],$b['division'])?:strcmp($a['name'],$b['name'])?:strcmp($a['receipt_date']??'',$b['receipt_date']??''));
                $result[]=['domain'=>$domain,'header'=>['adjustment_date'=>$date],'from'=>$date,'to'=>$date,'rows'=>$rows,'loss_scope'=>'DAY',
                    'query'=>['domain'=>$domain,'from'=>$date,'to'=>$date]];
            }
            return $result;
        });
    }

    private function movement_report(array $f): array
    {
        [$source,$params]=$this->source($f);
        $profile=$f['group']==='profile'?'profile_key':"''";
        $raw=$this->rows("SELECT source_id,division_id,location,uom_id,$profile profile_key,MAX(name) name,MAX(division) division,MAX(unit) unit,
            MAX(profile_name) profile_name,MAX(profile_brand) profile_brand,movement_type,ref_table,source_module,adjustment_category,unresolved,origin_out,
            SUM(delta) delta,SUM(value_delta) value_delta,COUNT(*) movements,SUM(missing_cost) missing_cost,
            MIN(movement_date) first_date,MAX(movement_date) last_date
            FROM ($source) movements GROUP BY source_id,division_id,location,uom_id,$profile,movement_type,ref_table,source_module,adjustment_category,unresolved,origin_out",$params);
        $groups=[];$totals=array_fill_keys(array_keys(Shrinkage_policy::LABELS),0.0);$missingCost=0;$unresolved=0;
        foreach ($raw as $r) {
            $key=hash('sha256',json_encode([$f['domain'],(int)$r['source_id'],(int)$r['division_id'],$r['location'],(int)$r['uom_id'],$r['profile_key']]));
            if (!isset($groups[$key])) $groups[$key]=$r+['key'=>$key,'qty'=>array_fill_keys(array_keys($totals),0.0),'value'=>array_fill_keys(array_keys($totals),0.0),'records'=>0,'unknown'=>0,'missing'=>0];
            $bucket=Shrinkage_policy::bucket($r);
            $groups[$key]['qty'][$bucket]+=Shrinkage_policy::amount($bucket,(float)$r['delta']);
            $value=Shrinkage_policy::amount($bucket,(float)$r['value_delta']);
            $groups[$key]['value'][$bucket]+=$value;$totals[$bucket]+=$value;
            $groups[$key]['records']+=(int)$r['movements'];$groups[$key]['missing']+=(int)$r['missing_cost'];
            $missingCost+=(int)$r['missing_cost'];
            if ($bucket==='unresolved') {$unresolved+=(int)$r['movements'];$groups[$key]['unknown']+=(int)$r['movements'];}
        }
        foreach ($groups as &$g) {
            $g['loss']=array_sum(array_intersect_key($g['qty'],array_flip(Shrinkage_policy::LOSS)));
            $g['loss_value']=array_sum(array_intersect_key($g['value'],array_flip(Shrinkage_policy::LOSS)));
            $base=$f['domain']==='MATERIAL'?'purchase':'produced';
            $g['received']=$g['qty'][$base]+$g['qty']['transfer_in'];
            $g['ratio_base']=Shrinkage_policy::ratio($g['loss'],$g['qty'][$base]);
            $g['ratio_received']=Shrinkage_policy::ratio($g['loss'],$g['received']);
            $g['ratio_usage']=Shrinkage_policy::ratio($g['loss'],$g['qty']['pos']+$g['qty']['production']);
        }
        unset($g);
        $detail=null;$details=[];$detailCount=0;
        if ($f['detail']!=='' && isset($groups[$f['detail']])) {
            $detail=$groups[$f['detail']];$where='source_id=? AND COALESCE(division_id,0)=? AND location=? AND uom_id=?';
            $dp=array_merge($params,[$detail['source_id'],(int)$detail['division_id'],$detail['location'],$detail['uom_id']]);
            if ($f['group']==='profile') {$where.=' AND profile_key=?';$dp[]=$detail['profile_key'];}
            $detailCount=(int)$this->rows("SELECT COUNT(*) n FROM ($source) movements WHERE $where",$dp)[0]['n'];
            $offset=(min($f['detail_page'],max(1,(int)ceil($detailCount/50)))-1)*50;
            $details=$this->rows("SELECT * FROM ($source) movements WHERE $where ORDER BY movement_date DESC,id DESC LIMIT 50 OFFSET $offset",$dp);
            foreach ($details as &$d) {$d['bucket']=Shrinkage_policy::bucket($d);$d['amount']=Shrinkage_policy::amount($d['bucket'],(float)$d['delta']);$d['amount_value']=Shrinkage_policy::amount($d['bucket'],(float)$d['value_delta']);}unset($d);
        }
        $all=array_values($groups);
        usort($all,static fn($a,$b)=>($b['loss_value']<=>$a['loss_value'])?:strcmp($a['name'].' '.$a['division'],$b['name'].' '.$b['division']));
        $page=min($f['page'],max(1,(int)ceil(count($all)/$f['size'])));
        return ['rows'=>array_slice($all,($page-1)*$f['size'],$f['size']),'total'=>count($all),'page'=>$page,
            'loss_sources'=>count(array_filter($all,static fn($r)=>$r['loss']>0.0001)),
            'totals'=>$totals,'missing_cost'=>$missingCost,'unresolved'=>$unresolved,
            'detail'=>$detail,'details'=>$details,'detail_count'=>$detailCount,
            'detail_page'=>min($f['detail_page'],max(1,(int)ceil($detailCount/50)))];
    }
}

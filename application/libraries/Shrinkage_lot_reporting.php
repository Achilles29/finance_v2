<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Current net lot lifecycle. Issue allocations are mutable on partial voids, not an as-of ledger. */
trait Shrinkage_lot_reporting
{
    private function read_lot_snapshot(callable $read)
    {
        // Keep receipt balances and issue allocations in one DB snapshot during concurrent POS writes.
        // CI's nested transaction handling preserves a caller's transaction (including read-only probes).
        if (!$this->db->trans_begin()) throw new RuntimeException('Snapshot laporan belum dapat dibuka.');
        try {
            $result=$read();
            if (!$this->db->trans_status()) throw new RuntimeException('Snapshot laporan belum dapat dibaca.');
            $this->db->trans_commit();
            return $result;
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }

    private function lot_tables(string $domain): array
    {
        return $domain==='MATERIAL'
            ? ['inv_material_fifo_lot','inv_material_fifo_issue_log','inv_material_fifo_issue_line']
            : ['inv_component_lot','inv_component_lot_issue_log','inv_component_lot_issue_line'];
    }

    private function selected_lots(array $f): array
    {
        [$lot,$issue,$line]=$this->lot_tables($f['domain']);
        $material=$f['domain']==='MATERIAL';
        $location=$material?'l.destination_type':'l.location_type';
        if ($material) {
            $sql="SELECT l.id,l.lot_no,l.receipt_date,l.division_id,l.source_table,l.source_id receipt_source_id,
                l.unit_cost,l.status,l.qty_in received,l.qty_out issued,l.qty_balance remaining,
                l.destination_type location,l.content_uom_id uom_id,
                COALESCE(l.material_id,i.material_id,-l.item_id,0) source_id,
                COALESCE(m.material_name,i.item_name,'Bahan belum terpetakan') name,
                COALESCE(d.name,'Tanpa divisi') division,COALESCE(u.code,'?') unit
                FROM $lot l LEFT JOIN mst_item i ON i.id=l.item_id
                LEFT JOIN mst_material m ON m.id=COALESCE(l.material_id,i.material_id)
                LEFT JOIN mst_operational_division d ON d.id=l.division_id
                LEFT JOIN mst_uom u ON u.id=l.content_uom_id
                WHERE l.location_scope='DIVISION' AND l.division_id>0";
        } else {
            $sql="SELECT l.id,l.lot_no,l.receipt_date,l.division_id,l.source_table,l.source_id receipt_source_id,
                l.unit_cost,l.status,l.qty_in_total received,l.qty_out_total issued,l.qty_balance remaining,
                l.location_type location,l.component_id source_id,l.uom_id,
                COALESCE(c.component_name,'Component belum terpetakan') name,
                COALESCE(d.name,'Tanpa divisi') division,COALESCE(u.code,'?') unit
                FROM $lot l LEFT JOIN mst_component c ON c.id=l.component_id
                LEFT JOIN mst_operational_division d ON d.id=l.division_id
                LEFT JOIN mst_uom u ON u.id=l.uom_id WHERE l.status<>'VOID' AND l.division_id>0";
        }
        $params=[];
        if ($f['division']>0) {$sql.=' AND l.division_id=?';$params[]=$f['division'];}
        if ($f['location']==='EVENT') $sql.=" AND RIGHT($location,6)='_EVENT'";
        elseif ($f['location']==='REGULAR') $sql.=" AND RIGHT($location,6)<>'_EVENT'";
        $activity="SELECT 1 FROM $line il JOIN $issue h ON h.id=il.issue_id
            WHERE il.lot_id=l.id AND h.status='POSTED' AND il.qty_out>0.0001";
        if (isset($f['_document_table'],$f['_document_id'])) {
            $sql.=" AND (EXISTS ($activity AND h.source_table=? AND h.source_id=?)
                OR EXISTS (SELECT 1 FROM inv_stock_cutoff_event ce WHERE ce.stock_domain=? AND ce.lot_id=l.id AND ce.source_table=? AND ce.source_id=?))";
            $params[]=$f['_document_table'];$params[]=(int)$f['_document_id'];
            $params[]=$f['domain'];$params[]=$f['_document_table'];$params[]=(int)$f['_document_id'];
        } else {
            $sql.=" AND (l.receipt_date BETWEEN ? AND ? OR EXISTS ($activity AND h.issue_date BETWEEN ? AND ?)
                OR EXISTS (SELECT 1 FROM inv_stock_cutoff_event ce WHERE ce.stock_domain=? AND ce.lot_id=l.id AND ce.event_date BETWEEN ? AND ?))";
            $params=array_merge($params,[$f['from'],$f['to'],$f['from'],$f['to'],$f['domain'],$f['from'],$f['to']]);
        }
        $sql='SELECT * FROM ('.$sql.') lots';
        if ($f['q']!=='') {$sql.=" WHERE LOCATE(?,CONCAT(name,' ',lot_no))>0";$params[]=$f['q'];}
        return $this->rows($sql,$params);
    }

    private function lot_issue_sql(string $domain,array $ids): string
    {
        [, $issue,$line]=$this->lot_tables($domain);
        $ids=implode(',',array_map('intval',$ids));
        if ($domain==='MATERIAL') {
            $join="LEFT JOIN inv_stock_adjustment_line a ON h.source_table='inv_stock_adjustment'
                AND a.id=h.source_line_id AND a.adjustment_id=h.source_id";
            $adjust="WHEN h.source_table='inv_stock_adjustment' THEN CASE
                WHEN a.spoil_issue_id=h.id THEN 'spoil' WHEN a.waste_issue_id=h.id THEN 'waste'
                WHEN a.process_loss_issue_id=h.id THEN 'process' WHEN a.variance_issue_id=h.id THEN 'minus'
                ELSE 'adjustment' END";
        } else {
            $join="LEFT JOIN inv_component_adjustment_line a ON h.source_table='inv_component_adjustment'
                AND a.id=h.source_line_id AND a.adjustment_id=h.source_id";
            // Legacy component issues do not persist their category. Never apportion a mixed line by guesswork.
            $adjust="WHEN h.source_table='inv_component_adjustment' THEN CASE
                WHEN a.qty_spoil>0 AND a.qty_waste=0 AND a.qty_adjust_neg=0 THEN 'spoil'
                WHEN a.qty_waste>0 AND a.qty_spoil=0 AND a.qty_adjust_neg=0 THEN 'waste'
                WHEN a.qty_adjust_neg>0 AND a.qty_spoil=0 AND a.qty_waste=0 THEN 'minus'
                ELSE 'adjustment' END";
        }
        $sql="SELECT il.id,il.lot_id,h.issue_date movement_date,h.issue_no movement_no,
            CASE $adjust
                WHEN h.source_table='pos_stock_commit' OR h.source_module='POS' THEN 'pos'
                WHEN h.source_table='inv_component_batch' OR h.source_module='PRODUCTION_BATCH' THEN 'production'
                WHEN h.source_table IN ('inv_stock_transfer','inv_component_transfer','pur_store_request_fulfillment') THEN 'transfer_out'
                WHEN h.source_module IN ('DIVISION_RECONCILE','COMPONENT_RECONCILE','MANUAL_REPAIR') THEN 'correction'
                ELSE 'other_out' END bucket,
            il.qty_out amount,il.total_cost amount_value,h.source_table ref_table,h.source_id ref_id,h.notes
            FROM $line il JOIN $issue h ON h.id=il.issue_id $join
            WHERE il.lot_id IN ($ids) AND h.status='POSTED' AND il.qty_out>0.0001";
        return $sql.' UNION ALL '.$this->lot_physical_sql($domain,$ids);
    }

    private function lot_physical_sql(string $domain,string $ids): string
    {
        $material=$domain==='MATERIAL';
        $header=$material?'inv_stock_adjustment':'inv_component_adjustment';
        $line=$header.'_line';
        [, $issue]=$this->lot_tables($domain);
        $spoil=$material?'a.qty_spoil_content':'a.qty_spoil';
        $waste=$material?'a.qty_waste_content':'a.qty_waste';
        $minus=$material?'a.qty_variance_content':'a.qty_adjust_neg';
        $process=$material?'a.qty_process_loss_content':'0';
        $loss="($spoil+$waste+$minus+$process)";
        // A structural audit is physical loss only when its complete allocation reconciles with the posted count.
        return "SELECT -e.id id,e.lot_id,e.event_date movement_date,h.adjustment_no movement_no,
            CASE WHEN $spoil=$loss THEN 'spoil' WHEN $waste=$loss THEN 'waste'
                WHEN $minus=$loss THEN 'minus' WHEN $process=$loss THEN 'process' ELSE 'adjustment' END bucket,
            e.qty amount,e.total_value amount_value,e.source_table ref_table,e.source_id ref_id,
            'Adjustment hitung fisik: alokasi audit lot cocok dengan jumlah penyusutan dokumen.' notes
            FROM inv_stock_cutoff_event e JOIN $header h ON h.id=e.source_id AND h.status='POSTED'
            JOIN $line a ON a.id=e.source_line_id AND a.adjustment_id=h.id AND a.input_mode='PHYSICAL_COUNT'
            JOIN (SELECT ce.source_id,ce.source_line_id,SUM(IF(ce.direction='OUT',ce.qty,0)) net_qty,
                SUM(IF(ce.direction='IN',ce.qty,0)) incoming
                FROM inv_stock_cutoff_event ce
                WHERE ce.stock_domain='$domain' AND ce.source_table='$header'
                    AND NOT EXISTS (SELECT 1 FROM inv_stock_cutoff_event rev
                        WHERE rev.source_table='inv_stock_cutoff_event' AND rev.source_id=ce.id)
                GROUP BY ce.source_id,ce.source_line_id) audit
                ON audit.source_id=e.source_id AND audit.source_line_id=e.source_line_id
            WHERE e.stock_domain='$domain' AND e.source_table='$header' AND e.direction='OUT'
                AND e.lot_id IN ($ids) AND $loss>0.0001 AND ABS(audit.net_qty-$loss)<0.0001 AND audit.incoming=0
                AND NOT EXISTS (SELECT 1 FROM inv_stock_cutoff_event rev
                    WHERE rev.source_table='inv_stock_cutoff_event' AND rev.source_id=e.id)
                AND NOT EXISTS (SELECT 1 FROM $issue issued WHERE issued.source_table='$header'
                    AND issued.source_id=e.source_id AND issued.source_line_id=e.source_line_id AND issued.status='POSTED')";
    }

    private function receipt_bucket(array $lot): string
    {
        if ($lot['source_table']==='pur_purchase_receipt') return 'purchase';
        if ($lot['source_table']==='inv_component_batch') return 'produced';
        if (in_array($lot['source_table'],['pur_store_request_fulfillment','inv_stock_transfer','inv_component_transfer'],true)) return 'transfer_in';
        return 'other_in';
    }

    private function lot_identity(array $r): string
    {
        return implode('|',[(int)$r['source_id'],(int)$r['division_id'],$r['location'],(int)$r['uom_id']]);
    }

    public function report(array $f): array
    {
        return $this->read_lot_snapshot(fn()=>$this->build_lot_report($f));
    }

    private function build_lot_report(array $f): array
    {
        $lots=$this->selected_lots($f);
        $zero=array_fill_keys(array_keys(Shrinkage_policy::LABELS),0.0);
        $groups=[];$totals=$zero;$missing=0;$unresolved=0;$detail=null;$details=[];$detailCount=0;
        foreach ($lots as $lot) {
            $bucket=$this->receipt_bucket($lot);
            $r=$lot;
            $r['lot_id']=(int)$lot['id'];$r['key']=hash('sha256',$f['domain'].':lot:'.$lot['id']);
            $r['received']=(float)$lot['received'];$r['remaining']=(float)$lot['remaining'];
            $r['qty']=$zero;$r['value']=$zero;
            $r['qty'][$bucket]=$r['received'];$r['value'][$bucket]=$r['received']*(float)$lot['unit_cost'];
            $r['receipt_label']=Shrinkage_policy::LABELS[$bucket];
            $r['records']=1;$r['missing']=($r['received']>0 && (float)$lot['unit_cost']<=0)?1:0;
            $r['unknown']=0;$r['allocated']=0.0;$r['period_loss']=0.0;$r['document_loss']=0.0;
            $groups[$r['lot_id']]=$r;
        }
        $source='';
        if ($groups) {
            $source=$this->lot_issue_sql($f['domain'],array_keys($groups));
            $doc=isset($f['_document_table'])?'ref_table=? AND ref_id=?':'1=0';
            $params=[$f['from'],$f['to']];
            if (isset($f['_document_table'])) {$params[]=$f['_document_table'];$params[]=(int)$f['_document_id'];}
            $raw=$this->rows("SELECT lot_id,bucket,SUM(amount) amount,SUM(amount_value) amount_value,COUNT(*) records,
                SUM(amount_value=0) missing,SUM(IF(movement_date BETWEEN ? AND ?,amount,0)) period_amount,
                SUM(IF($doc,amount,0)) document_amount FROM ($source) allocations GROUP BY lot_id,bucket",$params);
            foreach ($raw as $r) {
                $g=&$groups[(int)$r['lot_id']];$bucket=$r['bucket'];
                $g['qty'][$bucket]+=(float)$r['amount'];$g['value'][$bucket]+=(float)$r['amount_value'];
                $g['allocated']+=(float)$r['amount'];$g['records']+=(int)$r['records'];$g['missing']+=(int)$r['missing'];
                if (in_array($bucket,Shrinkage_policy::LOSS,true)) {
                    $g['period_loss']+=(float)$r['period_amount'];$g['document_loss']+=(float)$r['document_amount'];
                }
                unset($g);
            }
        }
        foreach ($groups as &$g) {
            $g['loss']=array_sum(array_intersect_key($g['qty'],array_flip(Shrinkage_policy::LOSS)));
            $g['loss_value']=array_sum(array_intersect_key($g['value'],array_flip(Shrinkage_policy::LOSS)));
            $g['ratio_received']=Shrinkage_policy::ratio($g['loss'],$g['received']);
            $g['ratio_usage']=Shrinkage_policy::ratio($g['loss'],$g['qty']['pos']+$g['qty']['production']);
            $g['gap']=round($g['received']-$g['allocated']-$g['remaining'],4);
            $g['unknown']=(abs($g['gap'])>0.0001 || $g['qty']['adjustment']>0.0001)?1:0;
            $missing+=$g['missing'];$unresolved+=$g['unknown'];
            foreach ($g['value'] as $bucket=>$value) $totals[$bucket]+=$value;
            if ($f['detail']===$g['key']) $detail=$g;
        }
        unset($g);
        if ($detail) {
            $detailSource=$this->lot_issue_sql($f['domain'],[$detail['lot_id']]);
            $receipt=$this->receipt_bucket($detail);
            $receiptSql="SELECT 0 id,? lot_id,? movement_date,? movement_no,? bucket,? amount,? amount_value,
                ? ref_table,? ref_id,'Penerimaan / saldo awal lot' notes";
            $args=[$detail['lot_id'],$detail['receipt_date'],$detail['lot_no'],$receipt,$detail['received'],
                $detail['received']*(float)$detail['unit_cost'],$detail['source_table'],$detail['receipt_source_id']];
            $detailCount=$detail['records'];$page=min($f['detail_page'],max(1,(int)ceil($detailCount/50)));
            $offset=($page-1)*50;
            $details=$this->rows("SELECT * FROM ($receiptSql UNION ALL $detailSource) events ORDER BY movement_date DESC,id DESC LIMIT 50 OFFSET $offset",$args);
        }
        $coverage=[];
        if (!isset($f['_document_table'])) {
            $ledger=$this->movement_report(array_merge($f,['group'=>'global','size'=>PHP_INT_MAX,'page'=>1,'detail'=>'']));
            $allocated=[];
            foreach ($groups as $g) {$key=$this->lot_identity($g);$allocated[$key]=($allocated[$key]??0)+$g['period_loss'];}
            foreach ($ledger['rows'] as $r) {
                $difference=round($r['loss']-($allocated[$this->lot_identity($r)]??0),4);
                if (abs($difference)>0.0001) $coverage[]=['name'=>$r['name'],'division'=>$r['division'],'unit'=>$r['unit'],'difference'=>$difference];
            }
        }
        $all=array_values($groups);
        usort($all,static fn($a,$b)=>($b['loss_value']<=>$a['loss_value'])?:strcmp($a['name'],$b['name'])?:strcmp($b['receipt_date'],$a['receipt_date'])?:($b['lot_id']<=>$a['lot_id']));
        $page=min($f['page'],max(1,(int)ceil(count($all)/$f['size'])));
        return ['rows'=>array_slice($all,($page-1)*$f['size'],$f['size']),'total'=>count($all),'page'=>$page,
            'loss_sources'=>count(array_filter($all,static fn($r)=>$r['loss']>0.0001)),
            'totals'=>$totals,'missing_cost'=>$missing,'unresolved'=>$unresolved,'coverage'=>$coverage,
            'detail'=>$detail,'details'=>$details,'detail_count'=>$detailCount,
            'detail_page'=>min($f['detail_page'],max(1,(int)ceil($detailCount/50)))];
    }

    private function lot_notification_snapshot(array $f,string $table,int $id,array $header): ?array
    {
        $f['size']=PHP_INT_MAX;
        $documentFilter=$f+['_document_table'=>$table,'_document_id'=>$id];
        $context=$this->report($documentFilter);
        $rows=[];$allocated=[];
        foreach ($context['rows'] as $r) {
            if ($r['document_loss']<=0.0001) continue;
            $key=$this->lot_identity($r);$allocated[$key]=($allocated[$key]??0)+$r['document_loss'];
            $r['lifetime_loss']=$r['loss'];
            $r['lifetime_ratio_received']=$r['ratio_received'];
            $r['loss']=$r['document_loss'];$r['ratio_received']=Shrinkage_policy::ratio($r['loss'],$r['received']);
            $rows[]=$r;
        }
        // Physical-count/legacy postings may have no issue allocation. Keep their alert, without inventing a lot ratio.
        $document=$this->movement_report(array_merge($documentFilter,['group'=>'global','detail'=>'']));
        foreach ($document['rows'] as $r) {
            $loss=round($r['loss']-($allocated[$this->lot_identity($r)]??0),4);
            if ($loss<=0.0001) continue;
            $r['loss']=$loss;$r['received']=null;$r['ratio_received']=null;$r['receipt_date']=null;$r['unmapped']=true;
            $rows[]=$r;
        }
        if (!$rows) return null;
        return ['header'=>$header,'domain'=>$f['domain'],'from'=>$f['from'],'to'=>$f['to'],'rows'=>$rows,'loss_scope'=>'DOCUMENT',
            'query'=>['domain'=>$f['domain'],'from'=>$f['from'],'to'=>$f['to'],'division'=>$f['division']]];
    }
}

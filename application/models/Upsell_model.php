<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH.'libraries/Upsell_policy.php';

class Upsell_model extends CI_Model
{
    private array $memo=[];

    public function ready(): bool
    {
        foreach (['pos_upsell_rule','inv_material_fifo_lot','inv_component_lot','mst_product_recipe','inv_division_monthly_stock','inv_component_monthly_stock'] as $table) {
            if (!$this->db->table_exists($table)) return false;
        }
        return true;
    }

    private function rows(string $sql, array $params=[]): array
    {
        $q=$this->db->query($sql,$params);
        if (!$q) throw new RuntimeException('Data upsell belum dapat dibaca. Periksa log database.');
        return $q->result_array();
    }

    public function rules(): array
    {
        return $this->ready() ? $this->rows('SELECT * FROM pos_upsell_rule ORDER BY stock_domain,division_id,source_id') : [];
    }

    public function save_rule(array $input, int $actor, ?int $divisionScope): void
    {
        if (!$this->ready()) throw new RuntimeException('Migrasi upsell belum diterapkan.');
        if (!$this->db->field_exists('coverage_days','pos_upsell_rule')) throw new RuntimeException('Terapkan migrasi cakupan stok sebelum menyimpan aturan.');
        $domain=(string)($input['stock_domain']??'');
        $id=filter_var($input['source_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        $division=filter_var($input['division_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if (!in_array($domain,['MATERIAL','COMPONENT'],true) || $id===false || $division===false) throw new InvalidArgumentException('Identitas aturan tidak valid.');
        if ($divisionScope!==null && $division!==$divisionScope) throw new RuntimeException('Aturan hanya boleh diubah untuk divisi Anda.');
        if ($division>0 && !$this->rows('SELECT id FROM mst_operational_division WHERE id=?',[$division])) throw new InvalidArgumentException('Divisi tidak ditemukan.');
        if ($id>0 && !$this->rows('SELECT id FROM '.($domain==='MATERIAL'?'mst_material':'mst_component').' WHERE id=?',[$id])) throw new InvalidArgumentException('Bahan/component tidak ditemukan.');
        $mode=(string)($input['trigger_mode']??'AUTO');
        if (!in_array($mode,['AUTO','INCLUDE','EXCLUDE'],true)) throw new InvalidArgumentException('Mode pemicu tidak valid.');
        $data=['stock_domain'=>$domain,'source_id'=>$id,'division_id'=>$division,'trigger_mode'=>$mode,'updated_by'=>$actor?:null];
        foreach (['age_days','idle_days','near_expiry_days','coverage_days'] as $field) {
            $value=filter_var($input[$field]??($field==='coverage_days'?30:null),FILTER_VALIDATE_INT,['options'=>['min_range'=>in_array($field,['near_expiry_days','coverage_days'],true)?0:1,'max_range'=>3650]]);
            if ($value===false) throw new InvalidArgumentException('Batas hari harus berupa angka dalam rentang yang tersedia.');
            $data[$field]=$value;
        }
        $this->db->trans_begin();
        try {
            $before=$this->rows('SELECT * FROM pos_upsell_rule WHERE stock_domain=? AND source_id=? AND division_id=? FOR UPDATE',[$domain,$id,$division]);
            $this->db->query('INSERT INTO pos_upsell_rule (stock_domain,source_id,division_id,trigger_mode,age_days,idle_days,near_expiry_days,updated_by) VALUES (?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE trigger_mode=VALUES(trigger_mode),age_days=VALUES(age_days),idle_days=VALUES(idle_days),near_expiry_days=VALUES(near_expiry_days),updated_by=VALUES(updated_by)',[$domain,$id,$division,$mode,$data['age_days'],$data['idle_days'],$data['near_expiry_days'],$actor?:null]);
            $this->db->where('stock_domain',$domain)->where('source_id',$id)->where('division_id',$division)->update('pos_upsell_rule',['coverage_days'=>$data['coverage_days']]);
            $this->db->insert('pos_upsell_rule_audit',['actor_id'=>$actor?:null,'before_json'=>json_encode($before,JSON_THROW_ON_ERROR),'after_json'=>json_encode($data,JSON_THROW_ON_ERROR)]);
            if (!$this->db->trans_status() || !$this->db->trans_commit()) throw new RuntimeException('Aturan belum tersimpan.');
            $this->memo=[];
        } catch (Throwable $e) { $this->db->trans_rollback(); throw $e; }
    }

    public function analyse(?int $divisionScope=null): array
    {
        $cacheKey=(string)($divisionScope??0);
        if (isset($this->memo[$cacheKey])) return $this->memo[$cacheKey];
        if ($divisionScope!==null) {
            // Allocate globally first so separate division screens cannot promise
            // the same cross-division ingredient twice. Filter before returning.
            $data=$this->analyse(null);
            $data['rows']=array_values(array_filter($data['rows'],static fn($r)=>(int)$r['division_id']===$divisionScope && (int)$r['trigger']['division_id']===$divisionScope));
            foreach ($data['rows'] as &$row) $row['triggers']=array_values(array_filter($row['triggers'],static fn($t)=>(int)$t['division_id']===$divisionScope));
            unset($row);
            $data['lots']=array_values(array_filter($data['lots'],static fn($l)=>(int)$l['division_id']===$divisionScope));
            $data['evaluation']=array_values(array_filter($data['evaluation'],static fn($l)=>(int)$l['division_id']===$divisionScope));
            $data['rules']=array_values(array_filter($data['rules'],static fn($r)=>(int)$r['division_id']===0 || (int)$r['division_id']===$divisionScope));
            $data['divisions']=array_intersect_key($data['divisions'],[$divisionScope=>true]);
            return $this->memo[$cacheKey]=$data;
        }
        $empty=['rows'=>[],'lots'=>[],'evaluation'=>[],'rules'=>[],'divisions'=>[],'sources'=>[],'as_of'=>date('Y-m-d H:i:s'),'ready'=>false];
        if (!$this->ready()) return $empty;
        $today=date('Y-m-d'); $month=date('Y-m-01');
        $divisions=array_column($this->rows('SELECT id,code,name FROM mst_operational_division'),'name','id');
        $rules=$this->rules(); $ruleMap=[];
        foreach ($rules as $r) $ruleMap[$r['stock_domain'].'|'.$r['source_id'].'|'.$r['division_id']]=$r;
        $ruleFor=static function($domain,$id,$division)use($ruleMap){
            return $ruleMap["$domain|$id|$division"]??$ruleMap["$domain|$id|0"]??$ruleMap["$domain|0|$division"]??$ruleMap["$domain|0|0"]
                ??['trigger_mode'=>'AUTO','age_days'=>$domain==='MATERIAL'?14:7,'idle_days'=>7,'near_expiry_days'=>3];
        };
        $materials=array_column($this->rows('SELECT id,material_name name,content_uom_id uom_id FROM mst_material WHERE is_active=1'),null,'id');
        $components=array_column($this->rows('SELECT id,component_name name,uom_id,yield_qty,operational_division_id FROM mst_component WHERE is_active=1'),null,'id');
        $items=array_column($this->rows('SELECT id,material_id,default_usage_purpose FROM mst_item'),null,'id');
        $uoms=array_column($this->rows('SELECT id,code FROM mst_uom'),'code','id');
        $conversions=[];
        foreach ($this->rows('SELECT from_uom_id,to_uom_id,factor FROM mst_uom_conversion WHERE is_active=1 AND factor>0') as $c) {
            $conversions[$c['from_uom_id'].'|'.$c['to_uom_id']]=(float)$c['factor'];
        }
        $lots=$this->rows("SELECT 'MATERIAL' domain,l.id,l.material_id source_id,l.division_id,l.destination_type location,l.content_uom_id uom_id,
            l.lot_no,l.receipt_date,l.expiry_date,l.qty_balance,l.unit_cost,l.source_table,l.status,COALESCE(l.profile_key,'') profile_key,
            used.last_used
            FROM inv_material_fifo_lot l LEFT JOIN (
                SELECT x.lot_id,MAX(h.issue_date) last_used FROM inv_material_fifo_issue_line x
                JOIN inv_material_fifo_issue_log h ON h.id=x.issue_id WHERE h.status='POSTED' AND x.qty_out>0 GROUP BY x.lot_id
            ) used ON used.lot_id=l.id WHERE l.location_scope='DIVISION' AND l.qty_balance>0.0001 AND l.receipt_date<=?
            UNION ALL SELECT 'COMPONENT',l.id,l.component_id,l.division_id,l.location_type,l.uom_id,
            l.lot_no,l.receipt_date,l.expiry_date,l.qty_balance,l.unit_cost,l.source_table,l.status,'' profile_key,used.last_used
            FROM inv_component_lot l LEFT JOIN (
                SELECT x.lot_id,MAX(h.issue_date) last_used FROM inv_component_lot_issue_line x
                JOIN inv_component_lot_issue_log h ON h.id=x.issue_id WHERE h.status='POSTED' AND x.qty_out>0 GROUP BY x.lot_id
            ) used ON used.lot_id=l.id WHERE l.qty_balance>0.0001 AND l.receipt_date<=?",[$today,$today]);
        $monthly=$this->rows("SELECT 'MATERIAL' domain,material_id source_id,division_id,destination_type location,content_uom_id uom_id,
            COALESCE(profile_key,'') profile_key,SUM(closing_qty_content) qty,SUM(opening_qty_content) opening,SUM(in_qty_content) incoming,SUM(out_qty_content) outgoing
            FROM inv_division_monthly_stock WHERE month_key=? GROUP BY material_id,division_id,destination_type,content_uom_id,COALESCE(profile_key,'')
            UNION ALL SELECT 'COMPONENT',component_id,division_id,location_type,uom_id,'',SUM(closing_qty),SUM(opening_qty),SUM(in_qty),SUM(out_qty)
            FROM inv_component_monthly_stock WHERE month_key=? GROUP BY component_id,division_id,location_type,uom_id",[$month,$month]);
        $identity=static fn($r)=>Upsell_policy::key($r['domain'],(int)$r['source_id'],(int)$r['division_id'],str_ends_with($r['location'],'_EVENT')?'EVENT':'REGULAR',(int)$r['uom_id']);
        $balances=[];$profileBalances=[];$flows=[];
        foreach ($monthly as $r) {
            $key=$identity($r);$profileBalances[$key.'|'.$r['profile_key']]=(float)$r['qty'];
            $balances[$key]=($balances[$key]??0)+(float)$r['qty'];
            if (!isset($flows[$key])) $flows[$key]=$r+['key'=>$key];
            else foreach (['qty','opening','incoming','outgoing'] as $field) $flows[$key][$field]+=(float)$r[$field];
        }
        $usage=[];
        // Only actual POS / production consumption, not transfers, waste or stock repairs.
        foreach (['MATERIAL'=>['inv_material_fifo_lot','inv_material_fifo_issue_line','inv_material_fifo_issue_log','material_id','destination_type','content_uom_id'],
                  'COMPONENT'=>['inv_component_lot','inv_component_lot_issue_line','inv_component_lot_issue_log','component_id','location_type','uom_id']] as $domain=>$tables) {
            [$lotTable,$lineTable,$logTable,$source,$location,$uom]=$tables;
            foreach ($this->rows("SELECT '$domain' domain,l.$source source_id,l.division_id,l.$location location,l.$uom uom_id,
                SUM(x.qty_out) used30,
                SUM(CASE WHEN h.issue_date>=DATE_SUB(CURDATE(),INTERVAL 7 DAY) THEN x.qty_out ELSE 0 END) used7,
                SUM(CASE WHEN h.issue_date>=DATE_SUB(CURDATE(),INTERVAL 14 DAY) AND h.issue_date<DATE_SUB(CURDATE(),INTERVAL 7 DAY) THEN x.qty_out ELSE 0 END) previous7
                FROM $lineTable x JOIN $logTable h ON h.id=x.issue_id JOIN $lotTable l ON l.id=x.lot_id
                WHERE h.status='POSTED' AND h.source_module IN ('POS','PRODUCTION_BATCH') AND x.qty_out>0
                AND h.issue_date>=DATE_SUB(CURDATE(),INTERVAL 30 DAY) AND h.issue_date<CURDATE()
                GROUP BY l.$source,l.division_id,l.$location,l.$uom") as $r) $usage[$identity($r)]=$r;
            foreach ($this->rows("SELECT '$domain' domain,$source source_id,division_id,$location location,$uom uom_id,
                DATEDIFF(CURDATE(),MIN(receipt_date)) observed_days FROM $lotTable WHERE receipt_date<=CURDATE()
                GROUP BY $source,division_id,$location,$uom") as $r) $usage[$identity($r)]['observed_days']=(int)$r['observed_days'];
        }
        $supply=[];$totals=[];$profileTotals=[];$signals=[];$lotRows=[];$bad=[];
        foreach ($lots as $lot) {
            if ($lot['status']!=='OPEN') continue;
            $key=$identity($lot);$pk=$key.'|'.$lot['profile_key'];
            $totals[$key]=($totals[$key]??0)+(float)$lot['qty_balance'];
            $profileTotals[$pk]=($profileTotals[$pk]??0)+(float)$lot['qty_balance'];
        }
        foreach (array_unique(array_merge(array_keys($profileTotals),array_keys($profileBalances))) as $pk) {
            if (Upsell_policy::reconciliation($profileBalances[$pk]??null,$profileTotals[$pk]??0)!=='MATCH') {
                $parts=explode('|',$pk);array_pop($parts);$bad[implode('|',$parts)]=true;
            }
        }
        foreach ($lots as $lot) {
            $domain=$lot['domain']; $id=(int)$lot['source_id']; $div=(int)$lot['division_id'];
            $master=($domain==='MATERIAL'?$materials:$components)[$id]??null;
            if (!$master || !$div || !preg_match('/^(BAR|KITCHEN|ROASTERY)(_EVENT)?$/',$lot['location'])) continue;
            $scope=str_ends_with($lot['location'],'_EVENT')?'EVENT':'REGULAR';
            $key=Upsell_policy::key($domain,$id,$div,$scope,(int)$lot['uom_id']);
            $rule=$ruleFor($domain,$id,$div); $signal=Upsell_policy::lot_signal($lot,$rule,$today);
            $cover=Upsell_policy::coverage($balances[$key]??0,(float)($usage[$key]['used30']??0),(int)($usage[$key]['observed_days']??0),(int)($rule['coverage_days']??30));
            if ($signal['eligible'] && !isset($bad[$key]) && $cover['trigger'] && $rule['trigger_mode']!=='EXCLUDE') {
                $signal['trigger']=true;$signal['score']+=150;
                $signal['reasons'][]='Stok menumpuk: cakupan '.number_format($cover['days'],1,',','.').' hari';
            }
            if ($signal['eligible'] && !isset($bad[$key])) $supply[$key]=($supply[$key]??0)+(float)$lot['qty_balance'];
            if ($divisionScope!==null && $div!==$divisionScope) continue;
            $lot=array_merge($lot,$signal,['key'=>$key,'scope'=>$scope,'name'=>$master['name'],'division'=>$divisions[$div]??'-',
                'unit'=>$uoms[$lot['uom_id']]??'-','value'=>(float)$lot['qty_balance']*(float)$lot['unit_cost'],'rule'=>$rule,
                'monthly_qty'=>$balances[$key]??null,'open_lot_qty'=>$totals[$key]??0,'coverage_days'=>$cover['days'],
                'profile_monthly_qty'=>$profileBalances[$key.'|'.$lot['profile_key']]??null,
                'profile_lot_qty'=>$profileTotals[$key.'|'.$lot['profile_key']]??0,
                'reconciliation'=>$lot['status']!=='OPEN'?'CLOSED':(isset($bad[$key])?'VERIFY':'MATCH')]);
            if ($signal['trigger'] && $lot['status']==='OPEN') {
                if (!isset($signals[$key])) $signals[$key]=['key'=>$key,'domain'=>$domain,'id'=>$id,'name'=>$master['name'],'scope'=>$scope,'division_id'=>$div,'qty'=>0,'score'=>0,'reasons'=>[],'lots'=>[],'rule'=>$rule];
                $signals[$key]['qty']+=(float)$lot['qty_balance'];
                $signals[$key]['score']=max($signals[$key]['score'],$signal['score']);
                $signals[$key]['reasons']=array_values(array_unique(array_merge($signals[$key]['reasons'],$signal['reasons'])));
                $signals[$key]['lots'][]=$lot['lot_no'];
            }
            $lotRows[]=$lot;
        }
        $deficits=[];
        foreach ($this->rows("SELECT stock_domain,COALESCE(component_id,material_id) source_id,division_id,destination_type FROM inv_stock_deficit WHERE status='OPEN' AND qty_remaining>0.0001") as $d) {
            $scope=str_ends_with((string)$d['destination_type'],'_EVENT')?'EVENT':'REGULAR';
            $deficits[$d['stock_domain'].'|'.$d['source_id'].'|'.$d['division_id'].'|'.$scope]=true;
        }
        foreach (array_keys($totals+$balances) as $key) {
            $parts=explode('|',$key);array_pop($parts);
            if (isset($deficits[implode('|',$parts)])) $bad[$key]=true;
        }
        $recipes=[];
        foreach ($this->rows('SELECT * FROM mst_product_recipe ORDER BY product_id,line_no') as $r) $recipes[$r['product_id']][]=$r;
        $formula=[];
        foreach ($this->rows('SELECT * FROM mst_component_formula ORDER BY component_id,line_no') as $r) $formula[$r['component_id']][]=$r;
        $sales=[];
        foreach ($this->rows("SELECT l.product_id,o.order_scope,COALESCE(l.operational_division_id,p.default_operational_division_id) division_id,
            SUM(CASE WHEN o.paid_at>=DATE_SUB(CURDATE(),INTERVAL 6 DAY) THEN l.qty ELSE 0 END) sales7,SUM(l.qty) sales30
            FROM pos_order_line l JOIN pos_order o ON o.id=l.order_id JOIN mst_product p ON p.id=l.product_id
            WHERE o.paid_at>=DATE_SUB(CURDATE(),INTERVAL 29 DAY) AND o.paid_at<NOW() AND o.status IN ('PAID','REFUND_PARTIAL')
            AND l.line_status NOT IN ('VOID','REFUNDED_FULL') AND l.line_type<>'BUNDLE_HEADER' AND l.qty>0
            GROUP BY l.product_id,o.order_scope,COALESCE(l.operational_division_id,p.default_operational_division_id)") as $s) $sales[$s['product_id'].'|'.$s['order_scope'].'|'.$s['division_id']]=$s;
        $unposted=[];
        foreach ($this->rows("SELECT DISTINCT l.product_id,o.order_scope,cl.source_kind,COALESCE(cl.component_id,cl.material_id) source_id,
            cl.resolved_source_division_id,cl.required_uom_id FROM pos_order_line l JOIN pos_order o ON o.id=l.order_id
            JOIN pos_stock_commit_line cl ON cl.order_line_id=l.id JOIN pos_stock_commit c ON c.id=cl.commit_id
            WHERE o.ordered_at>=? AND o.status NOT IN ('VOID','REFUND_FULL','CANCELLED','REJECTED') AND l.qty>0
            AND l.line_status NOT IN ('VOID','REFUNDED_FULL') AND c.commit_status NOT IN ('REVERSED','VOID')
            AND cl.committed_qty>cl.reversed_qty AND COALESCE(cl.movement_ref_type,'NONE') IN ('','NONE')",[$month]) as $r) {
            $unposted[$r['product_id'].'|'.$r['order_scope']]=true;
            $bad[Upsell_policy::key($r['source_kind'],(int)$r['source_id'],(int)$r['resolved_source_division_id'],$r['order_scope'],(int)$r['required_uom_id'])]=true;
        }
        foreach ($lotRows as &$lot) if ($lot['status']==='OPEN' && isset($bad[$lot['key']])) $lot['reconciliation']='VERIFY';
        unset($lot);
        $evaluation=[];
        foreach ($flows as $key=>$flow) {
            $master=($flow['domain']==='MATERIAL'?$materials:$components)[$flow['source_id']]??null;
            if (!$master || !preg_match('/^(BAR|KITCHEN|ROASTERY)(_EVENT)?$/',$flow['location'])) continue;
            if (abs((float)$flow['qty'])+abs((float)$flow['opening'])+abs((float)$flow['incoming'])+abs((float)$flow['outgoing'])<0.0001) continue;
            $rule=$ruleFor($flow['domain'],(int)$flow['source_id'],(int)$flow['division_id']);
            $cover=Upsell_policy::coverage((float)$flow['qty'],(float)($usage[$key]['used30']??0),(int)($usage[$key]['observed_days']??0),(int)($rule['coverage_days']??30));
            $evaluation[]=$flow+['name'=>$master['name'],'division'=>$divisions[$flow['division_id']]??'-',
                'scope'=>str_ends_with($flow['location'],'_EVENT')?'EVENT':'REGULAR','unit'=>$uoms[$flow['uom_id']]??'-',
                'used7'=>(float)($usage[$key]['used7']??0),'previous7'=>(float)($usage[$key]['previous7']??0),
                'coverage_days'=>$cover['days'],'overstock'=>$cover['trigger'] && !isset($bad[$key]),
                'reconciliation'=>isset($bad[$key])?'VERIFY':'MATCH','open_lot_qty'=>$totals[$key]??0];
        }
        usort($evaluation,static fn($a,$b)=>($b['overstock']<=>$a['overstock'])?:strcmp($a['division'].' '.$a['name'],$b['division'].' '.$b['name']));
        $rows=[];
        foreach ($this->rows('SELECT id,product_name,default_operational_division_id,stock_mode FROM mst_product WHERE is_active=1 AND show_pos=1 ORDER BY default_operational_division_id,product_name') as $product) {
            $div=(int)$product['default_operational_division_id'];
            // A scoped user never receives another division's product/revenue data.
            if ($divisionScope!==null && $div!==$divisionScope) continue;
            foreach (['REGULAR','EVENT'] as $scope) {
                $needs=[];$candidates=[];$invalid=false;
                $walk=function(array $r,int $sourceDiv,float $multiplier,bool $main,bool $indirect,array $path=[])use(&$walk,&$needs,&$candidates,&$invalid,$scope,$signals,$items,$materials,$components,$formula,$conversions){
                    $domain=$r['line_type'];$sourceDiv=(int)($r['source_division_id']?:$sourceDiv);
                    $id=$domain==='COMPONENT'?(int)($r['component_id']??0):(int)($items[$r['material_item_id']??0]['material_id']??$r['material_id']??0);
                    $master=($domain==='COMPONENT'?$components:$materials)[$id]??[];
                    $qty=(float)$r['qty']*$multiplier;
                    $uom=(int)($r['uom_id']??$master['uom_id']??0);
                    if (!$id || !$master || $qty<=0) {if (!$indirect) $invalid=true; return;}
                    if ($uom!==(int)$master['uom_id']) {
                        $factor=$conversions[$uom.'|'.$master['uom_id']]??null;
                        if ($factor===null) {if (!$indirect) $invalid=true; return;}
                        $qty*=$factor;$uom=(int)$master['uom_id'];
                    }
                    $key=Upsell_policy::key($domain,$id,$sourceDiv,$scope,$uom);
                    if (!$indirect && ($r['ingredient_role']??'MAIN')!=='OPTIONAL') $needs[$key]=($needs[$key]??0)+$qty;
                    $packaging=$domain==='MATERIAL' && ($items[$r['material_item_id']??0]['default_usage_purpose']??'BAHAN_BAKU')!=='BAHAN_BAKU';
                    if (isset($signals[$key]) && Upsell_policy::can_trigger($main,$packaging,$signals[$key]['rule']['trigger_mode'])) {
                        $candidate=$signals[$key];$candidate['indirect']=$indirect;$candidate['per_unit']=$qty;$candidate['recipe_role']='MAIN';
                        $candidates[]=$candidate;
                    }
                    if ($domain!=='COMPONENT' || in_array($id,$path,true) || count($path)>=8 || (float)$master['yield_qty']<=0) return;
                    $path[]=$id;
                    foreach ($formula[$id]??[] as $child) {
                        $child['component_id']=$child['sub_component_id'];
                        $walk($child,$sourceDiv,$qty/(float)$master['yield_qty'],$main,true,$path);
                    }
                };
                foreach ($recipes[$product['id']]??[] as $r) $walk($r,$div,1,($r['ingredient_role']??'')==='MAIN',false);
                if (!$candidates) continue;
                usort($candidates,static fn($a,$b)=>($a['indirect']<=>$b['indirect'])?:($b['score']<=>$a['score']));
                $trigger=$candidates[0];$capacity=Upsell_policy::capacity($needs,$supply);
                $verify=$invalid || isset($unposted[$product['id'].'|'.$scope]) || isset($bad[$trigger['key']]);
                $blockers=[];
                foreach (array_keys($needs) as $key) if (isset($bad[$key])) $verify=true;
                foreach ($needs as $key=>$required) {
                    if (($supply[$key]??0)+0.000001 >= $required) continue;
                    $parts=explode('|',$key);$source=($parts[0]==='MATERIAL'?$materials:$components)[(int)$parts[1]]??[];
                    $blockers[]=$source['name']??'Bahan belum terpetakan';
                }
                if ($product['stock_mode']==='MANUAL_OUT') $blockers[]='Produk disetel habis di POS';
                $state=$verify?'VERIFY':($trigger['indirect']?'PRODUCE':(($capacity>0 && $product['stock_mode']!=='MANUAL_OUT')?'READY':'BLOCKED'));
                $sale=$sales[$product['id'].'|'.$scope.'|'.$div]??['sales7'=>0,'sales30'=>0];
                $rows[]=['product_id'=>(int)$product['id'],'product_name'=>$product['product_name'],'division_id'=>$div,'division'=>$divisions[$div]??'-','scope'=>$scope,
                    'trigger'=>$trigger,'triggers'=>$candidates,'state'=>$state,'capacity'=>$capacity,'requirements'=>$needs,'blockers'=>array_values(array_unique($blockers)),
                    'trigger_capacity'=>(int)floor($trigger['qty']/($needs[$trigger['key']]??$trigger['per_unit'])),'score'=>$trigger['score']+((float)$sale['sales7']<=0?50:0),
                    'sales7'=>(float)$sale['sales7'],'sales30'=>(float)$sale['sales30']];
            }
        }
        usort($rows,static fn($a,$b)=>($b['score']<=>$a['score'])?:strcmp($a['product_name'],$b['product_name']));
        $rows=Upsell_policy::allocate($rows,$supply);
        usort($lotRows,static fn($a,$b)=>($b['score']<=>$a['score']));
        $sources=[];
        foreach (['MATERIAL'=>$materials,'COMPONENT'=>$components] as $domain=>$list) foreach ($list as $id=>$source) $sources[]=['domain'=>$domain,'id'=>$id,'name'=>$source['name']];
        if ($divisionScope!==null) {
            $divisions=array_intersect_key($divisions,[$divisionScope=>true]);
            $rules=array_values(array_filter($rules,static fn($r)=>(int)$r['division_id']===0 || (int)$r['division_id']===$divisionScope));
        }
        return $this->memo[$cacheKey]=['ready'=>true,'as_of'=>date('Y-m-d H:i:s'),'month'=>$month,'rows'=>$rows,'lots'=>$lotRows,'evaluation'=>$evaluation,'rules'=>$rules,'divisions'=>$divisions,'sources'=>$sources];
    }

    public function notification_message(): string
    {
        $data=$this->analyse();
        if (!$data['ready'] || !$data['rows']) return '';
        $lines=['PRIORITAS UPSELL | '.date('d-m-Y').' WIB'];
        $groups=[];
        foreach ($data['rows'] as $r) {
            $key=$r['division'].' / '.$r['scope'];
            if (count($groups[$key]??[])<3) $groups[$key][]=$r;
        }
        foreach ($groups as $group=>$rows) {
            $lines[]='';$lines[]=$group;
            foreach ($rows as $r) {
            $state=['READY'=>'Siap: target bersama '.$r['target'],'VERIFY'=>'Perlu verifikasi stok','PRODUCE'=>'Perlu produksi dahulu','BLOCKED'=>'Terkendala bahan / nonaktif POS'][$r['state']];
            $lines[]='- '.$r['product_name'].' | '.$state.' | '.$r['trigger']['name'].': '.implode(', ',array_slice($r['trigger']['reasons'],0,2));
            }
        }
        $lines[]='Target berbagi stok; bukan jaminan mutu. Periksa kondisi fisik dan kedaluwarsa. Tidak ada perubahan harga/stok otomatis.';
        return mb_strcut(implode("\n",$lines),0,3300,'UTF-8');
    }
}

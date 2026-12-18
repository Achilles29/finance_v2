<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Website_analytics extends MY_Controller
{
    public function index(): void
    {
        $this->require_permission('website.analytics','view');
        $today=date('Y-m-d');
        $range=(int)$this->input->get('days',true);
        if (!in_array($range,[1,7,30,90],true)) $range=30;
        $from=date('Y-m-d',strtotime('-'.($range-1).' days'));
        $prevFrom=date('Y-m-d',strtotime('-'.$range.' days',strtotime($from)));
        $prevEnd=date('Y-m-d',strtotime('-1 day',strtotime($from)));
        $site=(string)$this->input->get('site',true);
        if (!in_array($site,['core','member','landing'],true)) $site='landing';
        $tab=(string)$this->input->get('tab',true);
        if (!in_array($tab,['overview','pages','audience','identity','shop'],true)) $tab='overview';
        if ($tab==='shop' && $site==='core') $tab='overview';
        $canIdentity=$this->is_superadmin();
        if ($tab==='identity' && !$canIdentity) show_error('Identitas pengunjung hanya tersedia untuk Superadmin.',403);
        $ready=$this->db->table_exists('web_traffic_site_daily');
        $rows=$ready?$this->db->where('site',$site)->where('metric_date >=',$prevFrom)->where('metric_date <=',$today)->get('web_traffic_site_daily')->result_array():[];
        $series=[];$groups=[];$current=0;$previous=0;$unique=0;$previousDays=0;
        for($i=0;$i<$range;$i++) $series[date('Y-m-d',strtotime("+$i days",strtotime($from)))]=0;
        foreach($rows as $r){
            $d=$r['metric_date'];$dim=$r['dimension'];$b=$r['bucket'];$hits=(int)$r['hits'];
            $isTotal=$dim==='all';
            if($dim==='all' && $d<$from) $previousDays++;
            if($isTotal){
                if($d<$from) $previous+=$hits;
                else {$current+=$hits;$unique+=(int)$r['visitor_estimate'];$series[$d]+=$hits;}
            }
            if($d<$from)continue;
            $groups[$dim][$b]=($groups[$dim][$b]??0)+$hits;
        }
        foreach($groups as &$g) arsort($g);
        unset($g);
        $chartSeries=$series;
        if ($range===1) {
            $chartSeries=[];
            for ($hour=0;$hour<=(int)date('G');$hour++) {
                $key=str_pad((string)$hour,2,'0',STR_PAD_LEFT);
                $chartSeries[$key.':00']=(int)($groups['hour'][$key]??0);
            }
        }
        if ($site==='member' && $this->db->table_exists('web_traffic_shop_event')) {
            foreach ($this->db->query("SELECT event_code,SUM(hits) hits FROM web_traffic_shop_event WHERE event_code IN ('member_add','member_checkout') AND event_minute>=? AND event_minute<? GROUP BY event_code",[$from.' 00:00:00',date('Y-m-d',strtotime('+1 day')).' 00:00:00'])->result_array() as $event) $groups['event'][$event['event_code']]=(int)$event['hits'];
        }
        $identities=[];$networkVisitors=[];
        if ($tab==='identity' && $canIdentity) {
            $this->output->set_header('Cache-Control: private, no-store');
            require_once APPPATH.'libraries/Website_visitor_detail.php';
            $networkVisitors=Website_visitor_detail::read($site,$from,$today);
            $locations=[];
            foreach($networkVisitors as $visitor) if(!empty($visitor['ip']))$locations[$visitor['ip']]=$visitor['location']??'Tidak diketahui';
            $until=date('Y-m-d',strtotime('+1 day')).' 00:00:00';
            if ($site==='core') {
                $identities=$networkVisitors;$networkVisitors=[];
            } elseif ($site==='member' && $this->db->table_exists('web_traffic_member_daily')) {
                $map=[];
                foreach($this->db->query("SELECT a.member_id,COALESCE(m.member_name,CONCAT('Member #',a.member_id)) name,a.page,a.hits,a.last_seen,a.last_ip ip,a.device,a.os,a.browser,a.network_country FROM web_traffic_member_daily a LEFT JOIN crm_member m ON m.id=a.member_id WHERE a.metric_date BETWEEN ? AND ? ORDER BY a.last_seen DESC LIMIT 10000",[$from,$today])->result_array() as $r){
                    $key=$r['member_id'].'|'.$r['page'];
                    if(!isset($map[$key])){$map[$key]=$r;$map[$key]['hits']=0;$map[$key]['location']=$r['network_country']??$locations[$r['ip']??'']??'Tidak diketahui';}
                    $map[$key]['hits']+=(int)$r['hits'];
                }
                $identities=array_values($map);
            } elseif ($site==='landing' && $this->db->table_exists('shop_roastery_order')) {
                $identities=$this->db->query("SELECT recipient_name name,CONCAT('Pesanan ',order_no) page,1 hits,created_at last_seen FROM shop_roastery_order WHERE created_at>=? AND created_at<? ORDER BY created_at DESC LIMIT 500",[$from.' 00:00:00',$until])->result_array();
            }
            usort($identities,static fn($a,$b)=>strcmp($b['last_seen'],$a['last_seen']));
            $identities=array_slice($identities,0,500);
        }
        $this->render('landing_page/analytics',[
            'title'=>'Statistik Pengunjung Website','active_menu'=>'website.analytics','range'=>$range,'site'=>$site,'tab'=>$tab,'canIdentity'=>$canIdentity,'identities'=>$identities,'networkVisitors'=>$networkVisitors,
            'from'=>$from,'today'=>$today,'current'=>$current,'previous'=>$previous,'unique'=>$unique,'series'=>$series,'chartSeries'=>$chartSeries,'visitorKind'=>$site==='core'?'account':($this->input->get('visitor_kind',true)==='account'?'account':'network'),
            'groups'=>$groups,'previousDays'=>$previousDays,'refresh'=>$ready?$this->db->get_where('web_traffic_site_refresh',['site'=>$site])->row_array():null,
        ]);
    }
}

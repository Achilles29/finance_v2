<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** Signed movement accounting. Transfers never become consumption or loss. */
class Shrinkage_policy
{
    public const LABELS=[
        'purchase'=>'Pembelian langsung','produced'=>'Hasil produksi','transfer_in'=>'SR / transfer masuk',
        'pos'=>'Pemakaian POS','production'=>'Pemakaian produksi','spoil'=>'Spoil',
        'waste'=>'Waste','minus'=>'Penyesuaian minus','process'=>'Process loss',
        'discard'=>'Discard / buang','transfer_out'=>'Transfer keluar','other_in'=>'Masuk lainnya',
        'other_out'=>'Keluar lainnya','unresolved'=>'Reversal belum terpetakan',
        'adjustment'=>'Penyusutan belum terurai','correction'=>'Koreksi teknis lot',
    ];
    public const LOSS=['spoil','waste','minus','process','discard','adjustment'];
    public const INBOUND=['purchase','produced','transfer_in','other_in'];

    public static function bucket(array $r): string
    {
        $type=$r['movement_type'];$ref=$r['ref_table'];$module=$r['source_module'];
        if (!empty($r['unresolved']) || in_array($type,['VOID_REVERSE','VOID_OUT'],true)) return 'unresolved';
        if ($type==='PURCHASE_IN') return 'purchase';
        if ($type==='PRODUCTION_IN') return 'produced';
        if ($type==='TRANSFER_IN') return 'transfer_in';
        if ($type==='TRANSFER_OUT') return 'transfer_out';
        if (in_array($type,['SPOIL_OUT','SPOIL'],true)) return 'spoil';
        if (in_array($type,['WASTE_OUT','WASTE'],true)) return 'waste';
        if ($type==='PROCESS_LOSS_OUT') return 'process';
        if ($type==='DISCARDED_OUT') return 'discard';
        if (in_array($type,['VARIANCE_OUT','ADJUSTMENT_MINUS'],true)) return 'minus';
        if ($type==='ADJUSTMENT') {
            if (empty($r['origin_out'])) return 'other_in';
            return ['SPOILAGE'=>'spoil','WASTE'=>'waste','PROCESS_LOSS'=>'process','VARIANCE'=>'minus','ADJUSTMENT_PLUS'=>'other_in'][$r['adjustment_category']]??'minus';
        }
        if (in_array($type,['USAGE_OUT','USAGE','PRODUCTION_OUT'],true)) {
            if ($ref==='pos_stock_commit' || $module==='POS') return 'pos';
            if ($ref==='inv_component_batch' || $module==='PRODUCTION_BATCH' || $type==='PRODUCTION_OUT') return 'production';
            // SR usage can be a warehouse fulfillment; do not pretend it was sold.
            return 'other_out';
        }
        return in_array($type,['ADJUSTMENT_IN','ADJUSTMENT_PLUS','OPENING'],true)?'other_in':(!empty($r['origin_out'])?'other_out':'other_in');
    }

    public static function amount(string $bucket, float $signed): float
    {
        return in_array($bucket,self::INBOUND,true) || $bucket==='unresolved' ? $signed : -$signed;
    }

    public static function ratio(float $loss, float $base): ?float
    {
        return $base>0.0001 && $loss>=0 ? 100*$loss/$base : null;
    }

    public static function notification_text(array $snapshot): string
    {
        $clean=static fn($s)=>mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u',' ',(string)$s)),0,90);
        $n=static fn($v)=>rtrim(rtrim(number_format((float)$v,3,',','.'),'0'),',');
        $pct=static fn($v)=>$v===null?'tanpa basis':number_format($v,2,',','.').'%';
        $component=$snapshot['domain']==='COMPONENT';
        $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        $lossLabel=($snapshot['loss_scope']??'DOCUMENT')==='DAY'
            ? ($snapshot['header']['adjustment_date']===$today?'Susut hari ini':'Susut tanggal ini')
            : 'Susut transaksi ini';
        $lines=['PENYUSUTAN '.($component?'COMPONENT':'BAHAN BAKU'),
            date('d/m/Y',strtotime($snapshot['header']['adjustment_date'])),
            'Akumulasi, pemakaian & sisa: terkini sejak lot masuk.'];
        foreach (array_slice($snapshot['rows'],0,4) as $row) {
            $location=substr((string)$row['location'],-6)==='_EVENT'?'Event':'Reguler';
            $lines[]='';$lines[]=$clean($row['name']).' | '.$clean($row['division']).' / '.$location;
            $unit=$clean($row['unit']);
            $text=$lossLabel.' '.$n($row['loss']).' '.$unit;
            if (isset($row['received']) && empty($row['unmapped'])) {
                $source=(string)($row['source_table']??'');
                if ($component) $basis=$source==='inv_component_batch'?'hasil produksi':'saldo awal/koreksi/transfer';
                else $basis=$source==='pur_purchase_receipt'?'PO':(in_array($source,['pur_store_request_fulfillment','inv_stock_transfer'],true)?'SR/transfer':'saldo awal/koreksi');
                $lines[]='Lot masuk '.$n($row['received']).' '.$unit.' dari '.$basis.' | '.date('d/m/Y',strtotime($row['receipt_date']));
                $lines[]=$text.' ('.$pct($row['ratio_received']).')';
                if (isset($row['lifetime_loss'],$row['qty']['production'],$row['qty']['pos'],$row['remaining'])) {
                    $lines[]='Akumulasi susut '.$n($row['lifetime_loss']).' '.$unit.' ('.$pct($row['lifetime_ratio_received']??null).')';
                    $lines[]='Dipakai: produksi '.$n($row['qty']['production']).' '.$unit.' | sales/POS '.$n($row['qty']['pos']).' '.$unit;
                    $lines[]='Sisa '.$n($row['remaining']).' '.$unit;
                    $other=[];
                    foreach (['transfer_out'=>'Transfer keluar','other_out'=>'Keluar lain','correction'=>'Koreksi teknis'] as $bucket=>$label) {
                        if (abs((float)($row['qty'][$bucket]??0))>0.0001) $other[]=$label.' '.$n($row['qty'][$bucket]).' '.$unit;
                    }
                    if (abs((float)($row['gap']??0))>0.0001) $other[]='Koreksi/selisih lot '.$n($row['gap']).' '.$unit;
                    if ($other) $lines[]=implode(' | ',$other);
                } else $lines[]='Rincian akumulasi, pemakaian & sisa lot belum tersedia.';
            } else $lines[]=$text.'. Alokasi lot belum lengkap; akumulasi, pemakaian & sisa belum tersedia.';
        }
        if (count($snapshot['rows'])>4) $lines[]='+'.(count($snapshot['rows'])-4).' rincian lain di laporan.';
        return implode("\n",$lines);
    }

    public static function daily_messages(array $snapshot): array
    {
        $title='PENYUSUTAN '.($snapshot['domain']==='COMPONENT'?'COMPONENT':'BAHAN BAKU');
        $date=date('d/m/Y',strtotime($snapshot['header']['adjustment_date']));
        if (!$snapshot['rows']) return [$title."\n".$date."\nTidak ada penyusutan tercatat pada tanggal ini."];
        $messages=[];$chunks=array_chunk($snapshot['rows'],4);
        foreach ($chunks as $index=>$rows) {
            $part=$snapshot;$part['rows']=$rows;$part['loss_scope']='DAY';
            $body=self::notification_text($part);
            if (count($chunks)>1) $body.="\nBagian ".($index+1).'/'.count($chunks);
            $messages[]=$body;
        }
        return $messages;
    }
}

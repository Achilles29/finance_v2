<?php
declare(strict_types=1);

final class LrwfClaim
{
    public static function phone(string $value): string
    {
        $value = preg_replace('/[\s().-]+/', '', trim($value));
        if (str_starts_with($value, '+62')) $value = substr($value, 1);
        if (str_starts_with($value, '0')) $value = '62' . substr($value, 1);
        if (str_starts_with($value, '8')) $value = '62' . $value;
        return preg_match('/^628[0-9]{8,11}$/D', $value) ? $value : '';
    }

    public static function claim(PDO $db, string $phone, string $name = ''): array
    {
        $phone = self::phone($phone);
        if ($phone === '') throw new DomainException('Masukkan nomor WhatsApp yang valid.');
        $db->beginTransaction();
        try {
            $open = $db->query('SELECT claims_open FROM evt_lrwf_settings WHERE id=1 LOCK IN SHARE MODE')->fetchColumn();
            if (!$open) throw new DomainException('Klaim belum dibuka. Nantikan pengumuman panitia.');
            $q = $db->prepare('SELECT * FROM evt_lrwf_participant WHERE phone=? FOR UPDATE');
            $q->execute([$phone]);
            $participants = $q->fetchAll(PDO::FETCH_ASSOC);
            if (count($participants)>1) {
                $normalize=static fn(string $s): string => mb_strtolower(preg_replace('/\s+/u',' ',trim($s)));
                $participants=array_values(array_filter($participants,static fn(array $p): bool => $normalize($p['participant_name'])===$normalize($name)));
                if (count($participants)!==1) throw new DomainException('Nomor ini digunakan lebih dari satu peserta. Masukkan nama lengkap sesuai pendaftaran.');
            }
            $p = $participants[0] ?? null;
            if (!$p || $p['award'] === 'WINNER') throw new DomainException('Voucher tidak tersedia untuk nomor ini. Hubungi panitia jika diperlukan.');
            if ($p['voucher_issue_id']) {
                $q = $db->prepare('SELECT voucher_code,amount_snapshot,expired_at,voucher_status FROM pos_voucher_issue WHERE id=?');
                $q->execute([$p['voucher_issue_id']]);
                $v = $q->fetch(PDO::FETCH_ASSOC);
                if (!$v) throw new RuntimeException('Missing voucher');
            } else {
                $amount = $p['award'] === 'FAVORITE' ? 100000 : 50000;
                $q = $db->prepare("SELECT id,end_date FROM pos_voucher_campaign WHERE campaign_code=? AND is_active=1 AND voucher_type='AMOUNT' AND discount_value=? AND min_spend_amount=0 AND issue_mode='MEMBER_TARGETED'");
                $q->execute([$amount === 100000 ? 'LRWF-100K' : 'LRWF-50K',$amount]);
                $c = $q->fetch(PDO::FETCH_ASSOC);
                if (!$c || empty($c['end_date'])) throw new RuntimeException('Campaign unavailable');
                $now = new DateTimeImmutable('now',new DateTimeZone('Asia/Jakarta'));
                $expires = new DateTimeImmutable($c['end_date'].' 23:59:59',new DateTimeZone('Asia/Jakarta'));
                if ($now > $expires) throw new DomainException('Masa klaim voucher telah berakhir.');
                $v = ['voucher_code'=>strtoupper(bin2hex(random_bytes(5))), 'amount_snapshot'=>$amount,
                    'expired_at'=>$expires->format('Y-m-d H:i:s'),'voucher_status'=>'OPEN'];
                $q = $db->prepare("INSERT INTO pos_voucher_issue (voucher_issue_no,campaign_id,voucher_code,voucher_status,amount_snapshot,percent_snapshot,min_spend_amount,issued_at,expired_at,notes) VALUES (?,?,?,'OPEN',?,0,0,?,?,?)");
                $q->execute(['LRWF-'.bin2hex(random_bytes(12)), $c['id'],$v['voucher_code'],$amount,$now->format('Y-m-d H:i:s'),$v['expired_at'],'LRWF peserta #'.$p['id']]);
                $id = $db->lastInsertId();
                $q = $db->prepare('UPDATE evt_lrwf_participant SET voucher_issue_id=?,claimed_at=? WHERE id=?');
                $q->execute([$id,$now->format('Y-m-d H:i:s'),$p['id']]);
            }
            $db->commit();
            if ($v['voucher_status']==='OPEN' && strtotime($v['expired_at']) < time()) $v['voucher_status']='EXPIRED';
            return $v;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}

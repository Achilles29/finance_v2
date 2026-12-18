<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Menu_book_studio_model extends CI_Model
{
    const TABLE = 'menu_book_manual_page';

    public function products(): array
    {
        $rows=$this->db->select('p.id,p.product_name,p.selling_price,p.description,p.photo_path,p.product_division_id,p.product_category_id,d.name division,c.name category')
            ->from('mst_product p')->join('mst_product_division d','d.id=p.product_division_id','left')->join('mst_product_category c','c.id=p.product_category_id','left')
            ->where('p.is_active',1)->order_by('d.sort_order,d.id,c.sort_order,c.id,p.product_name,p.id')->get()->result_array();
        foreach ($rows as &$r) $r['photo_path']=$this->local_image((string)$r['photo_path']) ? $r['photo_path'] : '';
        return $rows;
    }

    public function local_image(string $path): ?string
    {
        if (!preg_match('#\Auploads/product/[a-zA-Z0-9_.-]+\z#D',$path)) return null;
        $root=realpath(FCPATH.'uploads/product'); $file=realpath(FCPATH.$path);
        return $root && $file && strpos($file,$root.DIRECTORY_SEPARATOR)===0 && is_file($file) ? $file : null;
    }

    public function default_design(string $division=''): array
    {
        return ['subtitle'=>$division,'brand'=>'NAMUA COFFEE & EATERY','footer'=>'Good food. Good moments.','background'=>'#F6EFE4','background_image'=>'','background_strength'=>15,'text'=>'#30241F','accent'=>'#8A4831','layout'=>'editorial','font'=>'serif','fit'=>'cover','logo'=>true,'description'=>true,'show_price'=>true,'title_size'=>62,'product_size'=>37];
    }

    public function backgrounds(): array
    {
        $files=glob(FCPATH.'assets/menu-book/backgrounds/*.{png,jpg,jpeg}',GLOB_BRACE)?:[];
        $names=array_map('basename',$files);sort($names);return $names;
    }

    public function item(array $p): array
    {
        return ['product_id'=>(int)$p['id'],'photo_id'=>(int)$p['id'],'name'=>$p['product_name'],'price'=>number_format((float)$p['selling_price'],0,',','.'),'description'=>mb_substr(trim(strip_tags((string)$p['description'])),0,180)];
    }

    public function seed(): int
    {
        if ($this->db->get_where('menu_book_manual_seed',['id'=>1])->num_rows()) return 0;
        $this->db->trans_begin();
        try {
            $this->db->query('INSERT IGNORE INTO menu_book_manual_seed(id) VALUES (1)');
            if (!$this->db->affected_rows()) {$this->db->trans_commit();return 0;}
            $groups=[];
            foreach ($this->products() as $p) $groups[$p['product_division_id'].':'.$p['product_category_id']][]=$p;
            $order=0;
            foreach ($groups as $group) foreach (array_chunk($group,3) as $chunk) {
                $p=$chunk[0];$design=$this->default_design($p['division']??'');
                if (($p['division']??'')==='FOOD') {$design['accent']='#795234';$design['background']='#FAF1DF';}
                elseif (($p['division']??'')==='ROASTERY') {$design['accent']='#45624B';$design['background']='#E9EDE1';}
                $this->db->insert(self::TABLE,['division_id'=>$p['product_division_id']?:null,'category_id'=>$p['product_category_id']?:null,'sort_order'=>++$order,'title'=>$p['category']?:'Menu','design_json'=>json_encode($design,JSON_THROW_ON_ERROR),'items_json'=>json_encode(array_map([$this,'item'],$chunk),JSON_THROW_ON_ERROR)]);
            }
            if (!$this->db->trans_status()||!$this->db->trans_commit()) throw new RuntimeException('Inisialisasi halaman gagal.');
            return $order;
        } catch(Throwable $e){$this->db->trans_rollback();throw $e;}
    }

    /** Add active products created or omitted after the initial seed without overwriting edits. */
    public function seed_missing_active_products(): int
    {
        $used=[];
        foreach($this->db->select('items_json')->get(self::TABLE)->result_array() as $row) {
            foreach(json_decode($row['items_json'],true)?:[] as $item) if(!empty($item['product_id'])) $used[(int)$item['product_id']]=true;
        }
        $groups=[];
        foreach($this->products() as $p) if(!isset($used[(int)$p['id']])) $groups[$p['product_division_id'].':'.$p['product_category_id']][]=$p;
        if(!$groups)return 0;
        $last=(int)$this->db->select_max('sort_order')->get(self::TABLE)->row()->sort_order;$inserted=0;
        $this->db->trans_begin();
        try {
            foreach($groups as $group) foreach(array_chunk($group,3) as $chunk) {
                $p=$chunk[0];$design=$this->default_design($p['division']??'');
                $this->db->insert(self::TABLE,['division_id'=>$p['product_division_id']?:null,'category_id'=>$p['product_category_id']?:null,'sort_order'=>++$last,'title'=>$p['category']?:'Menu','design_json'=>json_encode($design,JSON_THROW_ON_ERROR),'items_json'=>json_encode(array_map([$this,'item'],$chunk),JSON_THROW_ON_ERROR)]);
                if(!$this->db->affected_rows())throw new RuntimeException('Gagal menambahkan produk aktif ke buku menu.');$inserted+=count($chunk);
            }
            if(!$this->db->trans_status()||!$this->db->trans_commit())throw new RuntimeException('Sinkronisasi produk aktif gagal.');return $inserted;
        } catch(Throwable $e){$this->db->trans_rollback();throw $e;}
    }

    public function pages(): array
    {
        $rows=$this->db->select('s.*,d.name division,c.name category')->from(self::TABLE.' s')->join('mst_product_division d','d.id=s.division_id','left')->join('mst_product_category c','c.id=s.category_id','left')->order_by('s.sort_order,s.id')->get()->result_array();
        return array_map([$this,'decode'],$rows);
    }

    public function page(int $id): ?array
    {
        $r=$this->db->get_where(self::TABLE,['id'=>$id])->row_array();return $r?$this->decode($r):null;
    }

    private function decode(array $r): array
    {
        $r['design']=array_merge($this->default_design(),json_decode($r['design_json'],true)?:[]);$r['items']=json_decode($r['items_json'],true)?:[];
        unset($r['design_json'],$r['items_json']);return $r;
    }

    public function normalize(array $p): array
    {
        $str=static function($v,$max){return mb_substr(trim(strip_tags(is_scalar($v)?(string)$v:'')),0,$max);};
        $title=$str($p['title']??'',120); if ($title==='') throw new RuntimeException('Judul halaman wajib diisi.');
        $d=$this->default_design();$input=(array)($p['design']??[]);
        foreach (['subtitle'=>90,'brand'=>80,'footer'=>100] as $k=>$max) $d[$k]=$str($input[$k]??$d[$k],$max);
        foreach (['background','text','accent'] as $k) if (isset($input[$k])&&is_string($input[$k])&&preg_match('/^#[0-9a-fA-F]{6}$/D',$input[$k])) $d[$k]=$input[$k];
        if(in_array($input['background_image']??'', $this->backgrounds(),true))$d['background_image']=$input['background_image'];
        $d['background_strength']=max(0,min(70,(int)($input['background_strength']??15)));
        foreach (['layout'=>['editorial','grid','gallery'],'font'=>['serif','sans'],'fit'=>['cover','contain']] as $k=>$allowed) if (in_array($input[$k]??null,$allowed,true))$d[$k]=$input[$k];
        foreach (['logo','description','show_price'] as $k) $d[$k]=!empty($input[$k]);
        $d['title_size']=max(38,min(80,(int)($input['title_size']??62)));$d['product_size']=max(24,min(48,(int)($input['product_size']??37)));
        $items=[];$raw=(array)($p['items']??[]);if(count($raw)>6)throw new RuntimeException('Maksimal 6 produk per halaman.');
        foreach($raw as $i){if(!is_array($i))throw new RuntimeException('Data produk tidak valid.');$items[]=['product_id'=>max(0,(int)($i['product_id']??0)),'photo_id'=>max(0,(int)($i['photo_id']??0)),'name'=>$str($i['name']??'',100),'price'=>$str($i['price']??'',30),'description'=>$str($i['description']??'',180)];}
        $division=max(0,(int)($p['division_id']??0));$category=max(0,(int)($p['category_id']??0));
        if($division&&!$this->db->get_where('mst_product_division',['id'=>$division])->num_rows())throw new RuntimeException('Divisi tidak valid.');
        if($category&&!$this->db->get_where('mst_product_category',['id'=>$category,'product_division_id'=>$division])->num_rows())throw new RuntimeException('Kategori tidak sesuai divisi.');
        return ['title'=>$title,'division_id'=>$division?:null,'category_id'=>$category?:null,'sort_order'=>max(0,min(100000,(int)($p['sort_order']??0))),'design'=>$d,'items'=>$items];
    }

    public function save(array $p,int $actor): int
    {
        $data=$this->normalize($p);$id=max(0,(int)($p['id']??0));$rev=(int)($p['revision']??0);
        $data['design_json']=json_encode($data['design'],JSON_THROW_ON_ERROR);$data['items_json']=json_encode($data['items'],JSON_THROW_ON_ERROR);unset($data['design'],$data['items']);$data['updated_by']=$actor?:null;
        if($id){$data['revision']=$rev+1;$this->db->where(['id'=>$id,'revision'=>$rev])->update(self::TABLE,$data);if($this->db->affected_rows()!==1)throw new RuntimeException('Halaman berubah. Muat ulang sebelum menyimpan.');}
        else {if(!$this->db->insert(self::TABLE,$data))throw new RuntimeException('Halaman gagal dibuat.');$id=(int)$this->db->insert_id();}
        return $id;
    }

    public function photo_files(array $items): array
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',array_column($items,'photo_id')))));$map=[];
        if($ids)foreach($this->db->select('id,photo_path')->where_in('id',$ids)->get('mst_product')->result_array() as $p)$map[$p['id']]=$this->local_image((string)$p['photo_path']);
        return $map;
    }
}

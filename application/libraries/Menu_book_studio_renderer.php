<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** One shared renderer for the studio preview and print-ready A4 PDF. */
class Menu_book_studio_renderer
{
    private $im;
    private float $scale=1;
    private string $sans='/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    private string $bold='/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private string $serif='/usr/share/fonts/truetype/dejavu/DejaVuSerif.ttf';

    private function px(float $v): int {return (int)round($v*$this->scale);}
    private function color(string $hex): int {return imagecolorallocate($this->im,hexdec(substr($hex,1,2)),hexdec(substr($hex,3,2)),hexdec(substr($hex,5,2)));}
    private function rect(float $x,float $y,float $w,float $h,int $color): void {imagefilledrectangle($this->im,$this->px($x),$this->px($y),$this->px($x+$w)-1,$this->px($y+$h)-1,$color);}
    private function width(string $s,float $size,string $font): float {$box=imagettfbbox($size*.75*$this->scale,0,$font,$s);return abs($box[2]-$box[0])/$this->scale;}
    private function text(string $s,float $x,float $y,float $size,string $font,int $color): void {imagettftext($this->im,$size*.75*$this->scale,0,$this->px($x),$this->px($y),$color,$font,$s);}
    private function lines(string $s,float $width,float $size,string $font,int $max): array
    {
        $words=preg_split('/\s+/u',trim($s),-1,PREG_SPLIT_NO_EMPTY);$lines=[];$line='';
        foreach($words as $word){$trial=$line===''?$word:$line.' '.$word;if($this->width($trial,$size,$font)<=$width){$line=$trial;continue;}if($line!=='')$lines[]=$line;$line=$word;while($this->width($line,$size,$font)>$width&&mb_strlen($line)>1){$n=mb_strlen($line)-1;while($n>1&&$this->width(mb_substr($line,0,$n),$size,$font)>$width)$n--; $lines[]=mb_substr($line,0,$n);$line=mb_substr($line,$n);if(count($lines)>$max)break 2;}if(count($lines)>=$max)break;}
        if($line!=='')$lines[]=$line;
        if(count($lines)>$max){$lines=array_slice($lines,0,$max);$t=$lines[$max-1];while(mb_strlen($t)>0&&$this->width($t.'...',$size,$font)>$width)$t=mb_substr($t,0,-1);$lines[$max-1]=$t.'...';}
        return $lines;
    }
    private function block(string $s,float $x,float $y,float $w,float $size,string $font,int $color,int $max=2): float
    {foreach($this->lines($s,$w,$size,$font,$max) as $line){$this->text($line,$x,$y,$size,$font,$color);$y+=$size*1.22;}return $y;}

    private function photo(?string $file,float $x,float $y,float $w,float $h,string $fit,int $background,int $accent): void
    {
        $this->rect($x,$y,$w,$h,$background);
        $src=null;if($file&&is_file($file)){$info=@getimagesize($file);if($info&&$info[0]*$info[1]<=30000000&&filesize($file)<=25000000){$bytes=@file_get_contents($file);if($bytes!==false)$src=@imagecreatefromstring($bytes);}}
        if(!$src){$message='FOTO BELUM TERSEDIA';$size=max(12,min(24,$w/14));$this->text($message,$x+max(10,($w-$this->width($message,$size,$this->bold))/2),$y+$h/2,$size,$this->bold,$accent);return;}
        $sw=imagesx($src);$sh=imagesy($src);
        if($fit==='contain'){$ratio=min($w/$sw,$h/$sh);$dw=$sw*$ratio;$dh=$sh*$ratio;imagecopyresampled($this->im,$src,$this->px($x+($w-$dw)/2),$this->px($y+($h-$dh)/2),0,0,$this->px($dw),$this->px($dh),$sw,$sh);}
        else{$ratio=max($w/$sw,$h/$sh);$cw=min($sw,$w/$ratio);$ch=min($sh,$h/$ratio);imagecopyresampled($this->im,$src,$this->px($x),$this->px($y),(int)(($sw-$cw)/2),(int)(($sh-$ch)/2),$this->px($w),$this->px($h),(int)$cw,(int)$ch);}
        imagedestroy($src);
    }

    public function jpeg(array $page,array $photos,bool $print=false): string
    {
        $this->scale=$print?2:0.72;$this->im=imagecreatetruecolor($this->px(1240),$this->px(1754));imagealphablending($this->im,true);
        $d=$page['design'];$bg=$this->color($d['background']);$ink=$this->color($d['text']);$accent=$this->color($d['accent']);
        $font=$d['font']==='serif'?$this->serif:$this->bold;
        $this->rect(0,0,1240,1754,$bg);
        if(!empty($d['background_image'])&&preg_match('/\A[a-zA-Z0-9_.-]+\z/D',$d['background_image'])&&!empty($d['background_strength'])){
            $file=FCPATH.'assets/menu-book/backgrounds/'.$d['background_image'];
            $this->photo($file,0,0,1240,1754,'cover',$bg,$accent);
            $c=imagecolorsforindex($this->im,$bg);$overlay=imagecolorallocatealpha($this->im,$c['red'],$c['green'],$c['blue'],(int)round(127*$d['background_strength']/100));$this->rect(0,0,1240,1754,$overlay);
        }
        $this->rect(0,0,1240,14,$accent);$this->rect(64,66,1112,2,$accent);
        $this->block(mb_strtoupper($d['brand']),65,112,900,24,$this->bold,$accent,1);
        if($d['logo']){$logo=FCPATH.'assets/menu-book/logo/logo.png';$this->photo($logo,1060,76,110,110,'contain',$bg,$accent);}
        $this->block(mb_strtoupper($d['subtitle']),65,166,960,24,$this->sans,$accent,1);
        $titleSize=(float)$d['title_size'];$titleLines=$this->lines($page['title'],1110,$titleSize,$font,2);
        $this->block($page['title'],62,count($titleLines)>1?210:239,1110,$titleSize,$font,$ink,2);
        $this->rect(65,325,1110,2,$accent);
        $items=$page['items'];$n=count($items);$layout=$d['layout'];
        $top=355;$bottom=1615;$gap=28;
        if($n){
            $cols=$layout==='gallery'?min(3,$n):($layout==='grid'||$n>3?min(2,$n):1);$rows=(int)ceil($n/$cols);$h=($bottom-$top-($rows-1)*$gap)/$rows;$w=(1110-($cols-1)*$gap)/$cols;
            if($layout==='gallery'&&$cols>1&&$rows===1){$top+=180;$h=900;}
            foreach($items as $i=>$item){$x=65+($i%$cols)*($w+$gap);$y=$top+floor($i/$cols)*($h+$gap);$file=$photos[$item['photo_id']]??null;
                if($cols>1&&(int)floor($i/$cols)===$rows-1&&$n%$cols)$x+=(($cols-$n%$cols)*($w+$gap))/2;
                if($cols===1&&$layout==='editorial'&&$n===1){
                    $ih=920;$this->photo($file,$x,$y,$w,$ih,$d['fit'],$bg,$accent);$ty=$this->block($item['name'],$x,$y+$ih+72,$w,min(48,(float)$d['product_size']+5),$font,$ink,2);
                    if($d['show_price']&&$item['price']!=='')$ty=$this->block('Rp '.$item['price'],$x,$ty+10,$w,32,$this->bold,$accent,1);
                    if($d['description']&&$item['description']!=='')$this->block($item['description'],$x,$ty+8,$w,24,$this->sans,$ink,3);
                } elseif($cols===1&&$layout==='editorial'){
                    $iw=500;$left=$i%2===0;$ix=$left?$x:$x+$w-$iw;$tx=$left?$x+$iw+44:$x;
                    $this->photo($file,$ix,$y,$iw,$h,$d['fit'],$bg,$accent);
                    $this->rect($tx,$y+23,54,4,$accent);$size=min((float)$d['product_size'],$h/6.5);$ty=$this->block($item['name'],$tx,$y+70,$w-$iw-48,$size,$font,$ink,2);
                    if($d['show_price']&&$item['price']!=='')$ty=$this->block('Rp '.$item['price'],$tx,$ty+14,$w-$iw-48,30,$this->bold,$accent,1);
                    if($d['description']&&$item['description']!=='')$this->block($item['description'],$tx,$ty+14,$w-$iw-48,22,$this->sans,$ink,max(1,min(4,(int)floor(($y+$h-$ty-12)/27))));
                } else {
                    $size=min((float)$d['product_size'],$cols===3?28:36,$h/11);$textH=min($h*.48,$d['description']?210:150);$ih=$h-$textH;
                    $this->photo($file,$x,$y,$w,$ih,$d['fit'],$bg,$accent);$ty=$this->block($item['name'],$x,$y+$ih+$size+12,$w,$size,$font,$ink,2);
                    if($d['show_price']&&$item['price']!=='')$ty=$this->block('Rp '.$item['price'],$x,$ty+3,$w,min(27,$size),$this->bold,$accent,1);
                    if($d['description']&&$item['description']!==''&&$ty+20<$y+$h)$this->block($item['description'],$x,$ty+4,$w,20,$this->sans,$ink,max(1,min(3,(int)floor(($y+$h-$ty)/25))));
                }
            }
        }
        $this->rect(65,1650,1110,2,$accent);$this->block($d['footer'],65,1695,900,22,$this->sans,$accent,1);$this->text(str_pad((string)$page['sort_order'],2,'0',STR_PAD_LEFT),1100,1695,26,$this->bold,$accent);
        ob_start();imagejpeg($this->im,null,$print?94:86);$bytes=ob_get_clean();imagedestroy($this->im);return $bytes;
    }

    public function pdf(string $jpeg): string
    {
        $size=getimagesizefromstring($jpeg);$stream="q\n595.28 0 0 841.89 0 0 cm\n/Im0 Do\nQ\n";
        $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R] /Count 1 >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>',"<< /Type /XObject /Subtype /Image /Width {$size[0]} /Height {$size[1]} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($jpeg)." >>\nstream\n".$jpeg."\nendstream","<< /Length ".strlen($stream)." >>\nstream\n".$stream.'endstream'];
        $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[];foreach($objects as $i=>$obj){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$obj."\nendobj\n";}$xref=strlen($pdf);$pdf.="xref\n0 6\n0000000000 65535 f \n";foreach($offsets as $offset)$pdf.=sprintf("%010d 00000 n \n",$offset);return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    /** Build a multi-page A4 PDF from individual page image streams. */
    public function pdf_document(array $jpegs): string
    {
        if(!$jpegs)throw new RuntimeException('Dokumen tidak memiliki halaman.');
        $objects=[];$kids=[];
        $objects[1]='<< /Type /Catalog /Pages 2 0 R >>';
        foreach($jpegs as $i=>$jpeg){
            $pageId=3+$i*3;$imageId=$pageId+1;$contentId=$pageId+2;$kids[]="$pageId 0 R";
            $size=getimagesizefromstring($jpeg);if(!$size)throw new RuntimeException('Gambar halaman PDF tidak valid.');
            $stream="q\n595.28 0 0 841.89 0 0 cm\n/Im0 Do\nQ\n";
            $objects[$pageId]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /XObject << /Im0 '.$imageId.' 0 R >> >> /Contents '.$contentId.' 0 R >>';
            $objects[$imageId]="<< /Type /XObject /Subtype /Image /Width {$size[0]} /Height {$size[1]} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ".strlen($jpeg)." >>\nstream\n".$jpeg."\nendstream";
            $objects[$contentId]='<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        }
        $objects[2]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($kids).' >>';ksort($objects);
        $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];$last=max(array_keys($objects));
        foreach($objects as $id=>$obj){$offsets[$id]=strlen($pdf);$pdf.=$id." 0 obj\n".$obj."\nendobj\n";}
        $xref=strlen($pdf);$pdf.="xref\n0 ".($last+1)."\n0000000000 65535 f \n";for($i=1;$i<=$last;$i++)$pdf.=isset($offsets[$i])?sprintf("%010d 00000 n \n",$offsets[$i]):"0000000000 00000 f \n";
        return $pdf."trailer\n<< /Size ".($last+1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    /** Product images alternate left/right for a larger, uncropped plating reference. */
    public function plating_pdf(array $items,array $photoFiles,int $perPage=2): string
    {
        $font='/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';$regular='/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
        $perPage=max(1,min(3,$perPage));$pages=[];$sets=array_chunk($items,$perPage);
        foreach($sets as $pageItems){
            $im=imagecreatetruecolor(1240,1754);$white=imagecolorallocate($im,255,255,255);$ink=imagecolorallocate($im,44,39,36);$rule=imagecolorallocate($im,220,214,208);imagefill($im,0,0,$white);
            $three=count($pageItems)===3;
            $slots=$three?
                [['x'=>25,'y'=>22,'w'=>850,'h'=>540,'label_x'=>905,'label_y'=>295],['x'=>365,'y'=>607,'w'=>850,'h'=>540,'label_x'=>25,'label_y'=>880],['x'=>25,'y'=>1192,'w'=>850,'h'=>540,'label_x'=>905,'label_y'=>1465]]:
                (count($pageItems)===1?[['x'=>40,'y'=>90,'w'=>1160,'h'=>1560,'label_x'=>60,'label_y'=>70]]:[['x'=>40,'y'=>40,'w'=>1160,'h'=>780,'label_x'=>60,'label_y'=>25],['x'=>40,'y'=>900,'w'=>1160,'h'=>780,'label_x'=>60,'label_y'=>885]]);
            foreach($pageItems as $i=>$item){$slot=$slots[$i];$name=mb_strtoupper((string)$item['name']);$size=$three?25:(count($pageItems)===2?30:34);
                while($size>17&&abs((imagettfbbox($size,0,$font,$name)[2]??0))>($three?300:1090))$size--;
                $labelY=$slot['label_y'];imagettftext($im,$size,0,$slot['label_x'],$labelY,$ink,$font,$name);
                if($three)imageline($im,$slot['label_x'],$labelY+18,$slot['label_x']+300,$labelY+18,$rule);
                $file=$photoFiles[(int)$item['photo_id']]??null;
                if(!$file||!is_file($file))continue;
                $bytes=@file_get_contents($file);$src=$bytes!==false?@imagecreatefromstring($bytes):false;if(!$src)continue;
                $sw=imagesx($src);$sh=imagesy($src);$boxX=$slot['x'];$boxY=$slot['y'];$boxW=$slot['w'];$boxH=$slot['h'];
                // Preserve every source pixel. Center-fit the full photo so plate edges cannot be clipped.
                $scale=min($boxW/$sw,$boxH/$sh);$dw=(int)round($sw*$scale);$dh=(int)round($sh*$scale);
                $dx=(int)round($boxX+($boxW-$dw)/2);$dy=(int)round($boxY+($boxH-$dh)/2);
                imagecopyresampled($im,$src,$dx,$dy,0,0,$dw,$dh,$sw,$sh);imagedestroy($src);
            }
            ob_start();imagejpeg($im,null,94);$pages[]=ob_get_clean();imagedestroy($im);
        }
        return $this->pdf_document($pages);
    }
}

<?php
// Export mandiri: PDF dan XLSX asli, tanpa Composer atau ekstensi ZIP.
function sp_pdf($r) {
    $commands=[]; $pages=[];
    $text=function($x,$y,$str,$size=10,$bold=false,$center=false)use(&$commands){
        $str=(string)$str;
        $encoded=function_exists('iconv')?@iconv('UTF-8','Windows-1252//TRANSLIT',$str):false;
        $str=$encoded===false?preg_replace('/[^\x20-\x7e]/',' ',$str):preg_replace('/[\x00-\x1f\x7f]/',' ',$encoded);
        if($center) {
            $w=0; foreach(str_split($str) as $ch) $w += (strpos('ilI.,:;!|',$ch)!==false ? 0.27 : (strpos('MW@',$ch)!==false ? 0.85 : ($ch===' ' ? 0.28 : 0.54)));
            $x-=$w*$size/2;
        }
        $str=str_replace(['\\','(',')'],['\\\\','\\(','\\)'],$str);
        $commands[]=sprintf('BT /%s %s Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET',$bold?'F2':'F1',$size,$x,595-$y,$str);
    };
    $rect=function($x,$y,$w,$h,$fill=false)use(&$commands){
        $commands[]=sprintf('%s %.2F %.2F %.2F %.2F re %s',$fill?'0.80 0.94 0.98 rg':'0 0 0 RG',$x,595-$y-$h,$w,$h,$fill?'B':'S');
        if($fill)$commands[]='0 0 0 rg';
    };
    $commands[]='0.55 w 0 0 0 RG';
    $text(32,30,'BKK Kelas I Banjarmasin',10);
    $text(421,53,'LAPORAN PENGAMATAN PENGANGKUTAN/PENGIRIMAN JENAZAH',14,true,true);
    $text(421,71,'BALAI KEKARANTINAAN KESEHATAN KELAS I BANJARMASIN',13,true,true);
    $text(421,90,$r['period'],11,true,true);
    $widths=[30,190,57,59,59,59,59,59,59,70,70]; $x=[35];
    foreach($widths as $w)$x[]=end($x)+$w;
    $cell=function($col,$span,$y,$h,$lines,$fill=false,$bold=false,$size=9,$left=false)use($x,$rect,$text){
        $w=$x[$col+$span]-$x[$col];$rect($x[$col],$y,$w,$h,$fill);
        $lines=(array)$lines;$lineH=$size+2;$baseline=$y+($h-count($lines)*$lineH)/2+$size;
        foreach($lines as $i=>$line)$text($left?$x[$col]+4:$x[$col]+$w/2,$baseline+$i*$lineH,$line,$size,$bold,!$left);
    };
    $text(35,103,'1. Rekapitulasi per Wilayah Kerja',8,true);
    $y=108;
    $cell(0,1,$y,70,'No',true,true);$cell(1,1,$y,70,'Wilayah Kerja',true,true);
    $cell(2,9,$y,20,'Laporan Pengamatan Pengangkutan/Pengiriman Jenazah',true,true);
    $cell(2,1,$y+20,50,'Jumlah',true,true);
    foreach(['Sex','Kewarganegaraan','Penyebab Kematian',['Tujuan Pengiriman','Jenazah']] as $i=>$label)$cell(3+$i*2,2,$y+20,25,$label,true,true);
    foreach(['Pria','Wanita','Asing','WNI','Menular',['Tdk','Menular'],['Dalam','Negeri'],['Luar','Negeri']] as $i=>$label)$cell(3+$i,1,$y+45,25,$label,true,true);
    $y+=70;
    foreach($r['groups'] as $i=>$group){
        $cell(0,1,$y,20,(string)($i+1));$cell(1,1,$y,20,$group['name'],false,false,9,true);
        foreach($group['counts'] as $j=>$n)$cell(2+$j,1,$y,20,(string)$n);
        $y+=20;
    }
    $cell(0,2,$y,20,'Jumlah',true,true);
    foreach($r['totals'] as $j=>$n)$cell(2+$j,1,$y,20,(string)$n,true,true);
    $y+=36;
    foreach(explode("\n",wordwrap(sp_notes($r),133,"\n",true)) as $line){$text(35,$y,$line,8);$y+=11;}
    // Tabel rincian di bawah rekap; ulangi header pada halaman lanjutan.
    $detailWidths=[26,95,100,45,65,66,98,104,56,55,66];
    $detailX=[33];foreach($detailWidths as $w)$detailX[]=end($detailX)+$w;
    $wrap=function($str,$width,$size=8){
        $lines=[];
        foreach(preg_split('/\R/u',(string)$str)?:[''] as $part){
            $chars=preg_split('//u',$part,-1,PREG_SPLIT_NO_EMPTY)?:[];
            $line='';$used=0;$lastSpace=-1;
            foreach($chars as $ch){
                $cw=$size*(strpos('ilI.,:;!|',$ch)!==false?0.28:(strpos('MW@',$ch)!==false?0.9:($ch===' '?0.28:0.62)));
                if($used+$cw>$width && $line!==''){
                    // Putus pada spasi terakhir bila ada; kata yang sangat panjang dipotong aman.
                    if($lastSpace>=0){
                        $lines[]=rtrim(substr($line,0,$lastSpace));
                        $line=ltrim(substr($line,$lastSpace+1));
                        $used=0;foreach(preg_split('//u',$line,-1,PREG_SPLIT_NO_EMPTY)?:[] as $c)$used+=$size*(strpos('ilI.,:;!|',$c)!==false?0.28:(strpos('MW@',$c)!==false?0.9:($c===' '?0.28:0.62)));
                        if($used+$cw>$width && $line!==''){$lines[]=$line;$line='';$used=0;}
                    }else{$lines[]=$line;$line='';$used=0;}
                    $lastSpace=strrpos($line,' ');if($lastSpace===false)$lastSpace=-1;
                }
                if($ch===' ' && $line==='')continue;
                if($ch===' ')$lastSpace=strlen($line);
                $line.=$ch;$used+=$cw;
            }
            $lines[]=rtrim($line);
        }
        return $lines?:[''];
    };
    $newPage=function()use(&$commands,&$pages){
        if($commands)$pages[]=implode("\n",$commands);
        $commands=['0.55 w 0 0 0 RG'];
    };
    $detailRow=function($columns,$y,$height,$header=false)use($detailWidths,$detailX,$text,$rect){
        foreach($detailWidths as $i=>$width){
            $rect($detailX[$i],$y,$width,$height,$header);
            foreach($columns[$i]??[] as $j=>$line)$text($detailX[$i]+4,$y+11+$j*10,$line,8,$header);
        }
    };
    $detailHeader=function($y,$continued=false)use($wrap,$detailWidths,$detailRow,$text){
        $text(35,$y,'2. RINCIAN DATA PENGANGKUTAN/PENGIRIMAN JENAZAH'.($continued?' (LANJUTAN)':''),10,true);
        $y+=9;$headers=[];$n=1;
        foreach(sp_detail_headers() as $i=>$label){$headers[]=$wrap($label,$detailWidths[$i]-8);$n=max($n,count($headers[$i]));}
        $h=max(26,$n*10+7);$detailRow($headers,$y,$h,true);return $y+$h;
    };
    $y+=15;
    // Usahakan tabel pendek dan pengesahan tetap bersama pada satu halaman.
    $est=0;
    foreach($r['details'] as $num=>$values){
        $n=1;foreach(array_merge([(string)($num+1)],$values) as $i=>$v)$n=max($n,count($wrap($v,$detailWidths[$i]-8)));
        $est+=max(22,$n*10+7);
    }
    if($y>470 || ($r['details'] && $est+175<=520 && $y+$est+175>558)){$newPage();$y=35;}
    $y=$detailHeader($y);$limit=558;
    if(!$r['details']){
        $rect($detailX[0],$y,end($detailX)-$detailX[0],24);
        $text(421,$y+15,'Tidak ada data pada periode ini.',9,false,true);$y+=24;
    }
    foreach($r['details'] as $num=>$values){
        $cols=[];$max=1;
        foreach(array_merge([(string)($num+1)],$values) as $i=>$v){
            $cols[]=$wrap($v,$detailWidths[$i]-8);
            $max=max($max,count($cols[$i]));
        }
        $height=max(22,$max*10+7);
        // Pindahkan baris utuh jika muat pada halaman baru.
        if($y+$height>$limit && $height<=445){
            $newPage();$y=$detailHeader(35,true);
        }
        $offset=0;
        while($offset<$max){
            $capacity=(int)floor(($limit-$y-7)/10);
            if($capacity<1 || $limit-$y<22){
                $newPage();$y=$detailHeader(35,true);
                $capacity=(int)floor(($limit-$y-7)/10);
            }
            $take=min($capacity,$max-$offset);
            $chunk=[];foreach($cols as $col)$chunk[]=array_slice($col,$offset,$take);
            if($offset>0)$chunk[0]=[(string)($num+1)];
            $h=max(22,$take*10+7);$detailRow($chunk,$y,$h);
            $y+=$h;$offset+=$take;
            if($offset<$max){$newPage();$y=$detailHeader(35,true);}
        }
    }
    if($y+25>$limit){$newPage();$y=$detailHeader(35,true);}
    $rect($detailX[0],$y,end($detailX)-$detailX[0],23,true);
    $text(421,$y+15,'Jumlah data rincian: '.count($r['details']),9,true,true);$y+=23;
    $y+=16;
    $nameOffset=80;$nipOffset=95;
    if($y+95>565 && $y+72<=565){$nameOffset=57;$nipOffset=72;}
    if($y+$nipOffset>565){$newPage();$text(35,35,'Pengesahan Laporan',10,true);$y=64;}
    $text(67,$y,'Mengetahui',10);$text(500,$y,'Banjarmasin, '.sp_date(),10);
    $text(67,$y+15,'Kepala BKK Kelas I Banjarmasin',10);$text(500,$y+15,'Ketua Tim Kerja 2',10);
    $text(67,$y+$nameOffset,'Maman Sudirman, ST, M.Kes',10,true);$text(500,$y+$nameOffset,'Afiat Nafarin, SKM',10,true);
    $text(67,$y+$nipOffset,'NIP. 197001121994031004',10);$text(500,$y+$nipOffset,'NIP. 197307141998031002',10);
    $pages[]=implode("\n",$commands);
    // PDF asli dengan daftar halaman dan referensi objek dinamis.
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
    $kids=[];
    foreach($pages as $stream){
        $pageId=count($objects)+1;$contentId=$pageId+1;$kids[]=$pageId.' 0 R';
        $objects[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$contentId.' 0 R >>';
        $objects[]="<< /Length ".strlen($stream)." >>\nstream\n".$stream."\nendstream";
    }
    $objects[1]='<< /Type /Pages /Kids ['.implode(' ',$kids).'] /Count '.count($pages).' >>';
    $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];
    foreach($objects as $i=>$obj){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$obj."\nendobj\n";}
    $xref=strlen($pdf);$pdf.="xref\n0 ".count($offsets)."\n0000000000 65535 f \n";
    foreach(array_slice($offsets,1) as $offset)$pdf.=sprintf("%010d 00000 n \n",$offset);
    return $pdf."trailer\n<< /Size ".count($offsets)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
}
function sp_xml($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_XML1,'UTF-8');}
function sp_zip($files){
    $archive='';$dir='';$offset=0;$num=0;
    foreach($files as $name=>$body){
        $size=strlen($body);$crc=crc32($body);$len=strlen($name);
        $local=pack('VvvvvvVVVvv',0x04034b50,20,0,0,0,33,$crc,$size,$size,$len,0).$name.$body;
        $dir.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,0,33,$crc,$size,$size,$len,0,0,0,0,0,$offset).$name;
        $archive.=$local;$offset+=strlen($local);$num++;
    }
    return $archive.$dir.pack('VvvvvVVv',0x06054b50,0,0,$num,$num,strlen($dir),strlen($archive),0);
}
function sp_xlsx($report){
    $rows=[];$merges=[];$rowHeights=[];$detailColWidths=[6,29,24,14,17,17,29,29,20,17,28];
    $put=function($r,$c,$v,$style=0)use(&$rows){
        $ref=chr(65+$c).$r;
        $rows[$r][$c]='<c r="'.$ref.'" s="'.$style.'"'.(is_int($v)?'><v>'.$v.'</v></c>':' t="inlineStr"><is><t xml:space="preserve">'.sp_xml($v).'</t></is></c>');
    };
    $merge=function($r1,$c1,$r2,$c2,$v,$style=0)use(&$merges,$put){
        $merges[]=chr(65+$c1).$r1.':'.chr(65+$c2).$r2;
        for($r=$r1;$r<=$r2;$r++)for($c=$c1;$c<=$c2;$c++)$put($r,$c,$r===$r1&&$c===$c1?$v:'',$style);
    };
    $merge(1,0,1,10,'BKK Kelas I Banjarmasin',0);
    $merge(2,0,2,10,'LAPORAN PENGAMATAN PENGANGKUTAN/PENGIRIMAN JENAZAH',1);
    $merge(3,0,3,10,'BALAI KEKARANTINAAN KESEHATAN KELAS I BANJARMASIN',1);
    $merge(4,0,4,10,$report['period'],1);
    $merge(5,0,5,10,'1. Rekapitulasi per Wilayah Kerja',1);
    $merge(6,0,8,0,'No',2);$merge(6,1,8,1,'Wilayah Kerja',2);
    $merge(6,2,6,10,'Laporan Pengamatan Pengangkutan/Pengiriman Jenazah',2);$merge(7,2,8,2,'Jumlah',2);
    foreach(['Sex','Kewarganegaraan','Penyebab Kematian','Tujuan Pengiriman Jenazah'] as $i=>$label)$merge(7,3+$i*2,7,4+$i*2,$label,2);
    foreach(['Pria','Wanita','Asing','WNI','Menular','Tdk Menular','Dalam Negeri','Luar Negeri'] as $i=>$label)$put(8,3+$i,$label,2);
    $r=9;
    foreach($report['groups'] as $i=>$group){$put($r,0,$i+1,3);$put($r,1,$group['name'],4);foreach($group['counts'] as $j=>$n)$put($r,2+$j,$n,3);$r++;}
    $merge($r,0,$r,1,'Jumlah',2);foreach($report['totals'] as $j=>$n)$put($r,2+$j,$n,2);
    $merge($r+2,0,$r+2,10,sp_notes($report),5);$rowHeights[$r+2]=35;
    $d=$r+4;$merge($d,0,$d,10,'2. RINCIAN DATA PENGANGKUTAN/PENGIRIMAN JENAZAH',1);$rowHeights[$d]=26;
    $d++;foreach(sp_detail_headers() as $c=>$label)$put($d,$c,$label,2);$rowHeights[$d]=36;$d++;
    if(!$report['details']){$merge($d,0,$d,10,'Tidak ada data pada periode ini.',3);$d++;}
    foreach($report['details'] as $i=>$values){
        $put($d,0,$i+1,3);$maxLines=1;
        foreach($values as $j=>$value){
            $c=$j+1;$put($d,$c,$value,4);$lines=0;
            foreach(explode("\n",(string)$value) as $line)$lines+=max(1,(int)ceil(strlen($line)/max(5,$detailColWidths[$c]-2)));
            $maxLines=max($maxLines,$lines);
        }
        $rowHeights[$d]=min(409,max(24,$maxLines*15+8));$d++;
    }
    $merge($d,0,$d,10,'Jumlah data rincian: '.count($report['details']),2);
    $r=$d;
    $merge($r+4,1,$r+4,5,'Mengetahui');$merge($r+4,7,$r+4,10,'Banjarmasin, '.sp_date());
    $merge($r+5,1,$r+5,5,'Kepala BKK Kelas I Banjarmasin');$merge($r+5,7,$r+5,10,'Ketua Tim Kerja 2');
    $merge($r+10,1,$r+10,5,'Maman Sudirman, ST, M.Kes');$merge($r+10,7,$r+10,10,'Afiat Nafarin, SKM');
    $merge($r+11,1,$r+11,5,'NIP. 197001121994031004');$merge($r+11,7,$r+11,10,'NIP. 197307141998031002');
    ksort($rows);$rowXml='';
    foreach($rows as $n=>$cells){ksort($cells);$height=$rowHeights[$n]??(($n===7||$n===8)?31:20);$rowXml.='<row r="'.$n.'" ht="'.$height.'" customHeight="1">'.implode('',$cells).'</row>';}
    $mergeXml='';foreach($merges as $m)$mergeXml.='<mergeCell ref="'.$m.'"/>';
    $xml='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $main='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $rel='http://schemas.openxmlformats.org/package/2006/relationships';
    $office='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $styles=$xml.'<styleSheet xmlns="'.$main.'"><fonts count="2"><font><sz val="11"/><name val="Arial"/></font><font><b/><sz val="11"/><name val="Arial"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFCCEFF9"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf><xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment wrapText="1" vertical="center"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    $colXml='';foreach($detailColWidths as $i=>$width)$colXml.='<col min="'.($i+1).'" max="'.($i+1).'" width="'.$width.'" customWidth="1"/>';
    return sp_zip([
        '[Content_Types].xml'=>$xml.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels'=>$xml.'<Relationships xmlns="'.$rel.'"><Relationship Id="rId1" Type="'.$office.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml'=>$xml.'<workbook xmlns="'.$main.'" xmlns:r="'.$office.'"><sheets><sheet name="Pengamatan Jenazah" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels'=>$xml.'<Relationships xmlns="'.$rel.'"><Relationship Id="rId1" Type="'.$office.'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'.$office.'/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml'=>$styles,
        'xl/worksheets/sheet1.xml'=>$xml.'<worksheet xmlns="'.$main.'"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><sheetViews><sheetView workbookViewId="0" showGridLines="0"/></sheetViews><cols>'.$colXml.'</cols><sheetData>'.$rowXml.'</sheetData><mergeCells count="'.count($merges).'">'.$mergeXml.'</mergeCells><pageMargins left="0.25" right="0.25" top="0.4" bottom="0.4" header="0.1" footer="0.1"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>'
    ]);
}

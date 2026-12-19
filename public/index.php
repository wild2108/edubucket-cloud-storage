<?php
session_start();

$root = dirname(__DIR__);
$storage = $root . '/storage/buckets';
$allowed = ['pdf','docx','xlsx','jpg','jpeg'];
$defaults = [
 'bucket-akademik' => ['Data_Mahasiswa','Data_Nilai','Kartu_Rencana_Studi','Transkrip_Nilai'],
 'bucket-dosen' => ['Data_Dosen','RPS','Materi_Pengajaran'],
 'bucket-materi' => ['Materi_Kuliah','Modul','Presentasi'],
 'bucket-administrasi' => ['Surat_Menyurat','Keuangan','Dokumen_Institusi'],
 'bucket-arsip' => ['Arsip_Akademik','Arsip_Kegiatan','Arsip_Lulusan'],
];
if (!is_dir($storage)) mkdir($storage, 0775, true);
foreach ($defaults as $bucket => $folders) {
    $dir = $storage . '/' . $bucket;
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    foreach ($folders as $folder) if (!is_dir($dir.'/'.$folder)) mkdir($dir.'/'.$folder, 0775, true);
}
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
function safeName($s) { $s = preg_replace('/[^A-Za-z0-9_-]/', '_', trim($s)); return trim($s, '_-'); }
function flash($m,$type='success'){ $_SESSION['flash']=['m'=>$m,'t'=>$type]; }
function validBucket($b,$storage){ return $b && preg_match('/^[A-Za-z0-9_-]+$/',$b) && is_dir($storage.'/'.$b); }
function redirectTo($bucket='', $folder=''){ $url='?bucket='.rawurlencode($bucket); if($folder!=='') $url.='&folder='.rawurlencode($folder); header('Location: '.$url); exit; }
if (isset($_GET['open']) || isset($_GET['download'])) {
    $isDownload = isset($_GET['download']);
    $rel = str_replace('\\', '/', (string)($_GET[$isDownload ? 'download' : 'open']));
    $parts = explode('/', $rel);

    if (count($parts) < 2 || !validBucket($parts[0], $storage)) {
        http_response_code(404); exit('File tidak ditemukan');
    }
    foreach ($parts as $part) {
        if ($part === '' || $part === '.' || $part === '..') {
            http_response_code(400); exit('Path tidak valid');
        }
    }

    $path = $storage . '/' . $rel;
    $realPath = realpath($path);
    $realStorage = realpath($storage);
    if (!$realPath || !$realStorage || !is_file($realPath) ||
        strpos($realPath, $realStorage . DIRECTORY_SEPARATOR) !== 0) {
        http_response_code(404); exit('File tidak ditemukan');
    }

    // MIME eksplisit agar PDF dan gambar dibuka sebagai pratinjau di browser.
    $extension = strtolower(pathinfo($realPath, PATHINFO_EXTENSION));
    $mimeTypes = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];
    $mime = $mimeTypes[$extension] ?? 'application/octet-stream';
    $filename = basename($realPath);
    $asciiFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);

    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($realPath));
    header('Content-Disposition: ' . ($isDownload ? 'attachment' : 'inline') . '; filename="' . $asciiFilename . '"');
    header('Cache-Control: private, max-age=0, must-revalidate');
    readfile($realPath);
    exit;
}

if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) { flash('Sesi tidak valid. Muat ulang halaman.','error'); redirectTo(); }
    $action = $_POST['action'] ?? ''; $bucket = safeName($_POST['bucket'] ?? '');
    if ($action==='create_bucket') {
        $name=safeName($_POST['bucket_name']??'');
        if (!$name || strlen($name)>50) flash('Nama bucket wajib diisi (maksimal 50 karakter).','error');
        elseif (is_dir($storage.'/'.$name)) flash('Bucket sudah tersedia.','error');
        else { mkdir($storage.'/'.$name,0775,true); flash("Bucket {$name} berhasil dibuat."); $bucket=$name; }
        redirectTo($bucket);
    }
    if (!validBucket($bucket,$storage)) { flash('Pilih bucket yang valid.','error'); redirectTo(); }
    $base=$storage.'/'.$bucket;
    if ($action==='create_folder') {
        $folder=safeName($_POST['folder_name']??'');
        if (!$folder) flash('Nama folder tidak valid.','error');
        elseif (is_dir($base.'/'.$folder)) flash('Folder sudah ada.','error');
        else { mkdir($base.'/'.$folder,0775,true); flash("Folder {$folder} berhasil dibuat."); }
        redirectTo($bucket);
    }
    if ($action==='upload') {
        $folder=safeName($_POST['folder']??''); $dest=$base.($folder?'/'.$folder:'');
        if (!is_dir($dest) || ($folder && strpos(realpath($dest),realpath($base))!==0)) { flash('Folder tujuan tidak ditemukan.','error'); redirectTo($bucket); }
        $count=0; $errors=[];
        if (!empty($_FILES['files']['name'][0])) {
            foreach ($_FILES['files']['name'] as $i=>$original) {
                if ($_FILES['files']['error'][$i]!==UPLOAD_ERR_OK) { $errors[]=$original.': gagal diunggah'; continue; }
                $ext=strtolower(pathinfo($original,PATHINFO_EXTENSION));
                if (!in_array($ext,$allowed,true)) { $errors[]=$original.': format tidak didukung'; continue; }
                if ($_FILES['files']['size'][$i] > 20*1024*1024) { $errors[]=$original.': ukuran melebihi 20 MB'; continue; }
                $name=preg_replace('/[^A-Za-z0-9._-]/','_',basename($original));
                $target=$dest.'/'.$name; $n=1;
                while(file_exists($target)){ $target=$dest.'/'.pathinfo($name,PATHINFO_FILENAME).'_'.$n.'.'.$ext; $n++; }
                if(move_uploaded_file($_FILES['files']['tmp_name'][$i],$target)) $count++; else $errors[]=$original.': gagal disimpan';
            }
        }
        flash($count.' file berhasil diunggah.'.(count($errors)?' Catatan: '.implode('; ',$errors):''),$count?'success':'error');
        redirectTo($bucket, $folder);
    }
    if ($action==='delete_bucket') {
        if (isset($defaults[$bucket])) { flash('Bucket bawaan tidak dapat dihapus.','error'); redirectTo($bucket); }
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $f){ $f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname()); }
        rmdir($base); flash("Bucket {$bucket} berhasil dihapus."); redirectTo();
    }
}
$buckets = array_values(array_filter(
    scandir($storage),
    fn($x) =>
        $x !== '.' &&
        $x !== '..' &&
        $x !== 'lost+found' &&
        is_dir($storage . '/' . $x)
));

sort($buckets);
$selected=safeName($_GET['bucket']??''); if(!validBucket($selected,$storage)) $selected=$buckets[0]??'';
$search=trim($_GET['q']??''); $files=[]; $searchResults=[]; $folders=[]; $total=0;
$currentFolder=safeName($_GET['folder']??'');
if($selected){
 $base=$storage.'/'.$selected;
 // Folder navigation is limited to an existing direct child of the selected bucket.
 if($currentFolder!=='' && (!is_dir($base.'/'.$currentFolder) || realpath($base.'/'.$currentFolder)===false || strpos(realpath($base.'/'.$currentFolder), realpath($base).DIRECTORY_SEPARATOR)!==0)) $currentFolder='';
 foreach(scandir($base) as $d) if($d!=='.'&&$d!=='..'&&is_dir($base.'/'.$d)) $folders[]=$d;
 sort($folders);

 // Kumpulkan seluruh dokumen di bucket agar pencarian dapat menemukan file dari folder mana pun.
 $allFiles=[];
 $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS));
 foreach($it as $f){
   if($f->isDir()) continue;
   $rel=str_replace('\\','/',substr($f->getPathname(),strlen($storage)+1));
   $allFiles[]=['path'=>$rel,'name'=>basename($rel),'size'=>$f->getSize(),'time'=>$f->getMTime()];
 }
 $total=count($allFiles);

 // Isi folder aktif tetap ditampilkan di kartu Folder.
 foreach($allFiles as $item){
   $parts=explode('/',$item['path']);
   $itemFolder=count($parts)>2?$parts[1]:'';
   if(($currentFolder==='' && $itemFolder==='') || ($currentFolder!=='' && $itemFolder===$currentFolder)) $files[]=$item;
   if($search!=='' && (stripos($item['name'],$search)!==false || stripos($item['path'],$search)!==false)) $searchResults[]=$item;
 }
 usort($files,fn($a,$b)=>strcasecmp($a['name'],$b['name']));
 usort($searchResults,fn($a,$b)=>strcasecmp($a['name'],$b['name']));
}
$displayFiles=$search!=='' ? $searchResults : $files;
$flash=$_SESSION['flash']??null; unset($_SESSION['flash']);
function humanSize($n){ if($n<1024)return $n.' B'; if($n<1048576)return round($n/1024,1).' KB'; return round($n/1048576,1).' MB'; }
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>EduBucket — Cloud Storage</title>
<style>
:root{--green:#087f6b;--dark:#163b36;--bg:#f3f7f6;--line:#e2eae8;--muted:#71817e}*{box-sizing:border-box}body{margin:0;background:var(--bg);font:14px/1.5 Inter,Segoe UI,Arial,sans-serif;color:#20312e}.top{height:66px;background:#fff;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;padding:0 28px}.brand{font-size:19px;font-weight:800;color:var(--dark);letter-spacing:-.5px}.brand span{color:var(--green)}.tag{font-size:12px;color:var(--muted)}.layout{display:grid;grid-template-columns:265px 1fr;min-height:calc(100vh - 66px)}aside{background:#fff;border-right:1px solid var(--line);padding:22px 16px;display:flex;flex-direction:column}.side-title{font-size:11px;font-weight:800;color:#8b9996;letter-spacing:1px;margin:4px 10px 12px}.bucket-link{display:flex;justify-content:space-between;align-items:center;padding:11px 12px;border-radius:9px;text-decoration:none;color:#4a5b57;margin:2px 0}.bucket-link.active{background:#e8f5f2;color:#066d5d;font-weight:700}.count{font-size:11px;color:#8a9995}.create{margin-top:14px;border:1px solid var(--line);border-radius:10px;padding:13px}.create h4{margin:0 0 9px}.main{padding:28px;max-width:1400px;width:100%;margin:auto}.heading{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-bottom:22px}.eyebrow{color:var(--green);font-weight:700;font-size:11px;text-transform:uppercase;letter-spacing:1px}.heading h1{margin:3px 0;font-size:26px;color:var(--dark)}.sub{color:var(--muted)}.actions{display:flex;gap:8px;flex-wrap:wrap}.btn{border:0;border-radius:8px;padding:10px 14px;background:var(--green);color:white;font-weight:700;cursor:pointer;text-decoration:none;display:inline-block}.btn.light{background:#fff;color:#38534d;border:1px solid var(--line)}.btn.danger{background:#fff;color:#b34a4a;border:1px solid #f0dada}.btn.small{padding:7px 10px;font-size:12px}.panel{background:#fff;border:1px solid var(--line);border-radius:13px;padding:18px;margin-bottom:16px}.panel-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:13px}.panel h3{margin:0;font-size:15px;color:var(--dark)}input,select{width:100%;border:1px solid #dce6e3;border-radius:8px;padding:10px 11px;font:inherit;background:#fff;color:#243b36}input:focus,select:focus{outline:2px solid #c3e8df;border-color:var(--green)}.inline{display:flex;gap:8px}.inline input{min-width:0}.folders{display:grid;grid-template-columns:repeat(auto-fill,minmax(175px,1fr));gap:10px}.folder{border:1px solid var(--line);border-radius:10px;padding:13px;display:flex;gap:10px;align-items:center;color:#425852;text-decoration:none;transition:.15s}.folder:hover{border-color:var(--green);background:#f4faf8;transform:translateY(-1px)}.folder.current{border-color:var(--green);background:#e8f5f2;color:#066d5d;font-weight:700}.folder-nav{display:flex;align-items:center;gap:8px;margin:-2px 0 12px;color:var(--muted);font-size:13px}.folder-nav a{color:var(--green);text-decoration:none;font-weight:700}.folder-icon{font-size:22px}.folder-files{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:10px;margin-top:10px}.folder-file{display:flex;align-items:center;gap:10px;border:1px solid var(--line);border-radius:9px;padding:11px 12px;background:#fbfdfc;min-width:0}.folder-file .file-meta{min-width:0;flex:1}.folder-file .file-title{font-weight:650;color:#304a44;overflow-wrap:anywhere}.folder-file .file-size{font-size:11px;color:var(--muted)}.drop{display:flex;width:100%;min-height:150px;box-sizing:border-box;flex-direction:column;align-items:center;justify-content:center;border:1.5px dashed #9fc8bd;background:#f8fbfa;border-radius:11px;padding:30px 22px;margin-top:10px;text-align:center;color:#71817e;cursor:pointer;line-height:1.6;overflow-wrap:anywhere}.drop:hover{background:#f1faf7;border-color:var(--green)}.drop.drag{background:#e7f5f1;border-color:var(--green);border-style:solid}.drop strong{display:block;width:100%;text-align:center;color:#38534d;margin:0 0 5px;font-size:15px}.drop #fileNames{max-width:100%;text-align:center;overflow-wrap:anywhere}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:12px 10px;border-bottom:1px solid #edf1f0;white-space:nowrap}th{font-size:11px;text-transform:uppercase;letter-spacing:.6px;color:#83918e}td{font-size:13px}.file-name{font-weight:650;color:#304a44}.pill{background:#edf5f3;color:#42756a;border-radius:20px;padding:4px 8px;font-size:11px}.muted{color:var(--muted)}.alert{padding:12px 14px;border-radius:9px;margin-bottom:15px;background:#e8f5ef;color:#176548}.alert.error{background:#fff0ef;color:#a23b35}.search-panel{margin-bottom:16px}.search-form{width:100%;align-items:stretch}.search-form input{flex:1;min-width:180px}.search-form .btn{white-space:nowrap}.stats{display:flex;gap:10px;flex-wrap:wrap}.stat{background:#f7faf9;border:1px solid var(--line);border-radius:9px;padding:10px 14px;color:#647570}.stat b{color:var(--dark);font-size:17px;margin-right:5px}.empty{text-align:center;padding:30px;color:#8a9995}.bottom{margin-top:auto;padding:18px 10px 0;color:#9aa6a3;font-size:11px}@media(max-width:760px){.layout{grid-template-columns:1fr}aside{border-right:0;border-bottom:1px solid var(--line)}.main{padding:18px}.top{padding:0 16px}.heading{display:block}.actions{margin-top:12px}.create{max-width:100%}}
</style></head><body>
<header class="top"><div class="brand">Edu<span>Bucket</span></div><div class="tag">Cloud Storage • Institusi Pendidikan</div></header>
<div class="layout"><aside><div class="side-title">BUCKET STORAGE</div>
<?php foreach($buckets as $b): $n=0; $it2=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($storage.'/'.$b,FilesystemIterator::SKIP_DOTS)); foreach($it2 as $f)if($f->isFile())$n++; ?>
<a class="bucket-link <?= $selected===$b?'active':'' ?>" href="?bucket=<?=urlencode($b)?>"><span>▣ &nbsp;<?=htmlspecialchars($b)?></span><span class="count"><?=$n?></span></a>
<?php endforeach; ?>
<div class="create"><h4>＋ Buat bucket</h4><form method="post"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['csrf'])?>"><input type="hidden" name="action" value="create_bucket"><input name="bucket_name" placeholder="Nama bucket baru" required pattern="[A-Za-z0-9_-]+" maxlength="50" style="margin-bottom:8px"><button class="btn small" style="width:100%">Buat bucket</button></form></div><div class="bottom">@Wildanun Maknun 241011701054</div></aside>
<main class="main">
<?php if($flash): ?><div class="alert <?=$flash['t']==='error'?'error':''?>"><?=htmlspecialchars($flash['m'])?></div><?php endif; ?>
<?php if($selected): ?>
<div class="heading"><div><div class="eyebrow">Ruang penyimpanan</div><h1><?=htmlspecialchars($selected)?></h1><div class="sub"><?php
$bucketDescriptions = [
    'bucket-akademik' => 'Penyimpanan data mahasiswa',
    'bucket-dosen' => 'Penyimpanan data dosen',
    'bucket-materi' => 'Penyimpanan materi perkuliahan',
    'bucket-administrasi' => 'Dokumen administrasi',
    'bucket-arsip' => 'Penyimpanan arsip akademik',
];
echo htmlspecialchars($bucketDescriptions[$selected] ?? 'Kelola folder dan dokumen dalam bucket ini.');
?></div></div><div class="actions"><form method="post" onsubmit="return confirm('Hapus bucket ini beserta seluruh isinya?')"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['csrf'])?>"><input type="hidden" name="action" value="delete_bucket"><input type="hidden" name="bucket" value="<?=htmlspecialchars($selected)?>"><button class="btn danger small">Hapus bucket</button></form></div></div>
<div class="panel search-panel"><div class="panel-head"><div><h3>⌕ Pencarian dokumen</h3><div class="muted" style="font-size:12px;margin-top:3px">Cari file berdasarkan nama di seluruh dokumen dalam bucket ini.</div></div></div><form method="get" class="inline search-form"><input type="hidden" name="bucket" value="<?=htmlspecialchars($selected)?>"><input name="q" value="<?=htmlspecialchars($search)?>" placeholder="Ketik nama file atau kata kunci..." aria-label="Cari dokumen berdasarkan nama"><button class="btn" type="submit">Cari dokumen</button><?php if($search): ?><a class="btn light" href="?bucket=<?=urlencode($selected)?>">Reset</a><?php endif; ?></form><?php if($search): ?><div class="muted" style="font-size:12px;margin-top:9px">Hasil pencarian untuk <strong><?=htmlspecialchars($search)?></strong>: <?=count($searchResults)?> dokumen ditemukan.</div><?php endif; ?></div>
<div class="stats"><div class="stat"><b><?=count($folders)?></b> Folder</div><div class="stat"><b><?=$total?></b> File tersimpan</div><div class="stat"><b>20 MB</b> Maks. per file</div></div>
<div class="panel"><div class="panel-head"><h3>Folder</h3><form method="post" class="inline"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['csrf'])?>"><input type="hidden" name="action" value="create_folder"><input type="hidden" name="bucket" value="<?=htmlspecialchars($selected)?>"><input name="folder_name" placeholder="Nama folder baru" required pattern="[A-Za-z0-9_-]+"><button class="btn small">＋ Folder baru</button></form></div>
<?php if($currentFolder!==''): ?><div class="folder-nav"><a href="?bucket=<?=urlencode($selected)?>">Semua folder</a><span>›</span><strong><?=htmlspecialchars($currentFolder)?></strong></div><?php endif; ?>
<?php if($currentFolder===''): ?><?php if($folders): ?><div class="folders"><?php foreach($folders as $folder): ?><a class="folder" href="?bucket=<?=urlencode($selected)?>&amp;folder=<?=urlencode($folder)?>"><span class="folder-icon">📁</span><span><?=htmlspecialchars($folder)?></span></a><?php endforeach; ?></div><?php else: ?><div class="empty">Belum ada folder. Buat folder baru untuk mengorganisasi dokumen.</div><?php endif; ?><?php else: ?><div class="folder-nav"><span class="folder-icon">📂</span><strong><?=htmlspecialchars($currentFolder)?></strong></div><?php if($files): ?><div class="folder-files"><?php foreach($files as $f): ?><div class="folder-file"><span class="folder-icon">📄</span><div class="file-meta"><div class="file-title"><?=htmlspecialchars($f['name'])?></div><div class="file-size"><?=humanSize($f['size'])?></div></div><a class="btn light small" target="_blank" rel="noopener" href="?open=<?=rawurlencode($f['path'])?>">Buka</a> <a class="btn light small" href="?download=<?=rawurlencode($f['path'])?>">Unduh</a></div><?php endforeach; ?></div><?php else: ?><div class="empty">Belum ada dokumen di folder ini.</div><?php endif; ?><?php endif; ?></div>
<div class="panel"><div class="panel-head"><h3>Unggah file</h3><span class="muted">PDF, DOCX, XLSX, JPG • Maks. 20 MB/file</span></div><form method="post" enctype="multipart/form-data" id="uploadForm"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['csrf'])?>"><input type="hidden" name="action" value="upload"><input type="hidden" name="bucket" value="<?=htmlspecialchars($selected)?>"><div class="inline" style="margin-bottom:10px"><select name="folder"><option value="" <?=$currentFolder===''?'selected':''?>>Root bucket</option><?php foreach($folders as $folder): ?><option value="<?=htmlspecialchars($folder)?>" <?=$currentFolder===$folder?'selected':''?>><?=htmlspecialchars($folder)?></option><?php endforeach; ?></select><button class="btn" type="submit">Unggah file</button></div><label class="drop" id="drop"><strong>⬆ Seret dan letakkan file di sini</strong>atau klik untuk memilih satu atau beberapa file<input type="file" name="files[]" id="fileInput" multiple accept=".pdf,.docx,.xlsx,.jpg,.jpeg" required style="display:none"><div id="fileNames" class="muted" style="margin-top:7px"></div></label></form></div>
<div class="panel"><div class="panel-head"><h3><?=$search?'Hasil pencarian':'Daftar dokumen'?></h3><?php if($search): ?><span class="muted" style="font-size:12px">Pencarian mencakup seluruh folder dalam bucket ini.</span><?php endif; ?></div>
<div class="table-wrap"><table><thead><tr><th>Nama file</th><th>Folder</th><th>Ukuran</th><th>Terakhir diubah</th><th>Aksi</th></tr></thead><tbody>
<?php if($displayFiles): foreach($displayFiles as $f): $parts=explode('/',$f['path']); $folder=count($parts)>2?$parts[1]:'Root'; ?><tr><td class="file-name">📄 <?=htmlspecialchars($f['name'])?></td><td><span class="pill"><?=htmlspecialchars($folder)?></span></td><td><?=humanSize($f['size'])?></td><td><?=date('d/m/Y H:i',$f['time'])?></td><td><a class="btn light small" target="_blank" rel="noopener" href="?open=<?=rawurlencode($f['path'])?>">Buka</a> <a class="btn light small" href="?download=<?=rawurlencode($f['path'])?>">Unduh</a></td></tr><?php endforeach; else: ?><tr><td colspan="5" class="empty"><?=$search?'Tidak ada dokumen yang cocok dengan kata kunci “'.htmlspecialchars($search).'”. Periksa kembali nama file atau coba kata kunci lain.':($currentFolder!==''?'Folder ini belum memiliki file. Unggah dokumen ke folder ini.':'Belum ada file. Unggah dokumen atau buka folder tujuan.')?></td></tr><?php endif; ?>
</tbody></table></div></div>
<?php else: ?><div class="panel"><h3>Selamat datang di EduBucket</h3><p class="muted">Buat atau pilih bucket untuk mulai mengelola dokumen akademik.</p></div><?php endif; ?>
</main></div>
<script>
const input=document.getElementById('fileInput'),drop=document.getElementById('drop'),names=document.getElementById('fileNames');
if(input){drop.addEventListener('click',e=>{if(e.target!==input)input.click()});input.addEventListener('change',()=>{names.textContent=[...input.files].map(f=>f.name).join(', ')});['dragenter','dragover'].forEach(ev=>drop.addEventListener(ev,e=>{e.preventDefault();drop.classList.add('drag')}));['dragleave','drop'].forEach(ev=>drop.addEventListener(ev,e=>{e.preventDefault();drop.classList.remove('drag')}));drop.addEventListener('drop',e=>{if(e.dataTransfer.files.length){input.files=e.dataTransfer.files;names.textContent=[...input.files].map(f=>f.name).join(', ')}})}
</script></body></html>

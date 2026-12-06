<?php
require_once __DIR__ . '/../base/connection.php';
require_once __DIR__ . '/../base/baseFuncoes.php';
require_once __DIR__ . '/../base/verificaPlano.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header('Location: Login');
    exit;
}

$usuarioId = $_SESSION['usuario_id'];
$mensagem = '';
$tipoMensagem = '';

/* ================= SALVAR ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dadosCadastro = [
        'id' => $usuarioId,
        'EstadoCivil' => $_POST['EstadoCivil'] ?? '',
        'NumOab' => $_POST['OAB'] ?? '',
        'Rua' => $_POST['Rua'] ?? '',
        'NumeroEndereco' => $_POST['NumeroEndereco'] ?? '',
        'Cidade' => $_POST['Cidade'] ?? '',
        'UF' => strtoupper(trim($_POST['UF'] ?? '')),
        'CEP' => $_POST['CEP'] ?? '',
        'LogoBase64' => $_POST['LogoBase64'] ?? '',
        'Contato' => $_POST['Numero'] ?? '',
        'Documento' => $_POST['Documento'] ?? '',
        'Bairro' => $_POST['Bairro'] ?? ''
    ];

    /* A logo não é mais reenviada no formulário (evita página de 300KB+).
       Campo vazio = manter a logo atual; LogoRemover=1 = apagar. */
    if (!empty($_POST['LogoRemover'])) {
        $dadosCadastro['LogoBase64'] = '';
    } elseif ($dadosCadastro['LogoBase64'] === '') {
        $logoAtual = ExSqlNET('SELECT LogoBase64 FROM user WHERE id = ?', null, [$usuarioId]);
        $dadosCadastro['LogoBase64'] = $logoAtual[0]['LogoBase64'] ?? '';
    }

    $retorno = MeuCadastro($dadosCadastro, 'ATUALIZAR');
    if ($retorno === '') {
        $mensagem = 'Cadastro atualizado com sucesso!';
        $tipoMensagem = 'success';
    } else {
        $mensagem = 'Erro ao atualizar cadastro: ' . $retorno;
        $tipoMensagem = 'error';
    }
}

/* ================= CONSULTA ================= */
$dadosUsuario = ExSqlNET(
    "SELECT Nome, Email, EstadoCivil, NumOab, Rua, NumeroEndereco,
            Bairro, Cidade, UF, CEP, LogoBase64,
            Contato AS Numero, Documento
     FROM user
     WHERE id = ?",
    null,
    [$usuarioId]
);

if (!$dadosUsuario) {
    die('Usuário não encontrado.');
}

$usuario = $dadosUsuario[0];
$temLogo = !empty($usuario['LogoBase64']);
$hm = function ($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); };
$nomeUsuario = trim((string)($usuario['Nome'] ?? ''));
$iniciais = '';
foreach (array_slice(preg_split('/\s+/', $nomeUsuario) ?: [], 0, 2) as $parte) {
    $iniciais .= mb_strtoupper(mb_substr($parte, 0, 1, 'UTF-8'), 'UTF-8');
}
$camposPerfil = ['Documento', 'EstadoCivil', 'Numero', 'CEP', 'Cidade', 'Bairro', 'Rua', 'NumeroEndereco', 'UF'];
$preenchidos = 0;
foreach ($camposPerfil as $c) { if (!empty($usuario[$c])) $preenchidos++; }
$pctPerfil = (int)round($preenchidos / count($camposPerfil) * 100);
$pageTitle = 'Meu Cadastro'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmMeuCadastro.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmMeuCadastro.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content mc-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1>Meu Cadastro</h1>
            <p>Mantenha seus dados cadastrais, endereço e identidade visual atualizados.</p>
        </div>
        <div class="page-header-actions">
            <a href="Configuracao" class="btn btn-outline"><i class="fa-solid fa-gear"></i> Configurações</a>
            <button type="submit" form="formCadastro" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> Salvar alterações</button>
        </div>
    </div>

    <?php if ($mensagem): ?>
        <div class="alert <?= $tipoMensagem === 'success' ? 'alert-success' : 'alert-danger' ?>">
            <i class="fa-solid <?= $tipoMensagem === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
            <?= $hm($mensagem) ?>
        </div>
    <?php endif; ?>

    <!-- PERFIL -->
    <div class="mc-hero">
        <div class="mc-avatar <?= $temLogo ? 'has-logo' : '' ?>" id="mcAvatar">
            <?php if ($temLogo): ?>
                <img src="<?= $hm($usuario['LogoBase64']) ?>" alt="Logo" id="previewLogo">
            <?php else: ?>
                <span id="mcIniciais"><?= $hm($iniciais ?: '?') ?></span>
                <img src="" alt="Logo" id="previewLogo" style="display:none;">
            <?php endif; ?>
        </div>
        <div class="mc-hero-info">
            <h2><?= $hm($nomeUsuario) ?></h2>
            <div class="mc-hero-meta">
                <span><i class="fa-regular fa-envelope"></i> <?= $hm($usuario['Email'] ?? '') ?></span>
                <?php if (!empty($usuario['Documento'])): ?><span><i class="fa-regular fa-id-card"></i> <?= $hm($usuario['Documento']) ?></span><?php endif; ?>
                <?php if (!empty($usuario['Cidade'])): ?><span><i class="fa-solid fa-location-dot"></i> <?= $hm($usuario['Cidade']) ?><?= !empty($usuario['UF']) ? ' - ' . $hm($usuario['UF']) : '' ?></span><?php endif; ?>
            </div>
        </div>
        <div class="mc-progress">
            <div class="mc-progress-top"><span>Perfil completo</span><strong><?= $pctPerfil ?>%</strong></div>
            <div class="progress"><div class="progress-bar" style="width: <?= $pctPerfil ?>%"></div></div>
        </div>
    </div>

    <form method="POST" id="formCadastro">
        <div class="mc-grid">

            <!-- DADOS -->
            <section class="section-card mc-col-main">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-user"></i></div>
                    <div><h3>Dados cadastrais</h3><p>Nome e e-mail são definidos pelo administrador.</p></div>
                </div>
                <div class="section-card-body">
                    <div class="form-grid">
                        <div class="form-group col-6">
                            <label class="form-label" for="Nome">Nome</label>
                            <div class="mc-locked"><input class="form-control" type="text" id="Nome" value="<?= $hm($usuario['Nome'] ?? '') ?>" readonly><i class="fa-solid fa-lock"></i></div>
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label" for="Email">E-mail</label>
                            <div class="mc-locked"><input class="form-control" type="email" id="Email" value="<?= $hm($usuario['Email'] ?? '') ?>" readonly><i class="fa-solid fa-lock"></i></div>
                        </div>
                        <div class="form-group col-4">
                            <label class="form-label" for="Documento">CPF / CNPJ</label>
                            <input class="form-control" type="text" name="Documento" id="Documento" value="<?= $hm($usuario['Documento'] ?? '') ?>">
                        </div>
                        <div class="form-group col-4">
                            <label class="form-label" for="Numero">Contato</label>
                            <input class="form-control" type="text" name="Numero" id="Numero" placeholder="(00) 00000-0000" value="<?= $hm($usuario['Numero'] ?? '') ?>">
                        </div>
                        <div class="form-group col-4">
                            <label class="form-label" for="EstadoCivil">Estado civil</label>
                            <select class="form-control" name="EstadoCivil" id="EstadoCivil">
                                <option value="0">Selecione</option>
                                <option value="1" <?= (($usuario['EstadoCivil'] ?? '') == 1) ? 'selected' : '' ?>>Solteiro(a)</option>
                                <option value="2" <?= (($usuario['EstadoCivil'] ?? '') == 2) ? 'selected' : '' ?>>Casado(a)</option>
                                <option value="3" <?= (($usuario['EstadoCivil'] ?? '') == 3) ? 'selected' : '' ?>>Divorciado(a)</option>
                                <option value="4" <?= (($usuario['EstadoCivil'] ?? '') == 4) ? 'selected' : '' ?>>Viúvo(a)</option>
                                <option value="5" <?= (($usuario['EstadoCivil'] ?? '') == 5) ? 'selected' : '' ?>>União estável</option>
                            </select>
                        </div>
                        <div class="form-group col-4">
                            <label class="form-label" for="OAB">Número OAB</label>
                            <input class="form-control" type="text" name="OAB" id="OAB" value="<?= $hm($usuario['NumOab'] ?? '') ?>">
                        </div>
                    </div>
                </div>
            </section>

            <!-- LOGO -->
            <section class="section-card mc-col-side">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-regular fa-image"></i></div>
                    <div><h3>Logo</h3><p>Usada nos documentos e impressões.</p></div>
                </div>
                <div class="section-card-body">
                    <label class="mc-drop" for="LogoArquivo" id="mcDrop">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        <strong>Clique ou arraste uma imagem</strong>
                        <span>PNG, JPG ou SVG — até 2 MB</span>
                    </label>
                    <input type="file" id="LogoArquivo" accept="image/*" hidden>
                    <input type="hidden" name="LogoBase64" id="LogoBase64" value="">
                    <input type="hidden" name="LogoRemover" id="LogoRemover" value="">
                    <div class="mc-logo-status" id="mcLogoStatus">
                        <?= $temLogo ? '<i class="fa-solid fa-circle-check"></i> Logo cadastrada' : '<i class="fa-regular fa-circle"></i> Nenhuma logo cadastrada' ?>
                    </div>
                    <button type="button" class="btn btn-outline btn-sm w-full mc-remove" id="btnRemoverLogo" <?= $temLogo ? '' : 'style="display:none;"' ?>>
                        <i class="fa-solid fa-trash-can"></i> Remover logo
                    </button>
                </div>
            </section>

            <!-- ENDEREÇO -->
            <section class="section-card mc-col-full">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-location-dot"></i></div>
                    <div><h3>Endereço</h3><p>Digite o CEP para preencher o endereço automaticamente.</p></div>
                </div>
                <div class="section-card-body">
                    <div class="form-grid">
                        <div class="form-group col-2">
                            <label class="form-label" for="CEP">CEP</label>
                            <input class="form-control" type="text" name="CEP" id="CEP" inputmode="numeric" placeholder="00000-000" value="<?= $hm($usuario['CEP'] ?? '') ?>">
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label" for="Rua">Rua</label>
                            <input class="form-control" type="text" name="Rua" id="Rua" value="<?= $hm($usuario['Rua'] ?? '') ?>">
                        </div>
                        <div class="form-group col-2">
                            <label class="form-label" for="NumeroEndereco">Número</label>
                            <input class="form-control" type="text" name="NumeroEndereco" id="NumeroEndereco" value="<?= $hm($usuario['NumeroEndereco'] ?? '') ?>">
                        </div>
                        <div class="form-group col-2">
                            <label class="form-label" for="UF">UF</label>
                            <input class="form-control" type="text" maxlength="2" name="UF" id="UF" value="<?= $hm($usuario['UF'] ?? '') ?>">
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label" for="Bairro">Bairro</label>
                            <input class="form-control" type="text" name="Bairro" id="Bairro" value="<?= $hm($usuario['Bairro'] ?? '') ?>">
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label" for="Cidade">Cidade</label>
                            <input class="form-control" type="text" name="Cidade" id="Cidade" value="<?= $hm($usuario['Cidade'] ?? '') ?>">
                        </div>
                    </div>
                </div>
                <div class="section-card-footer">
                    <button type="submit" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> Salvar alterações</button>
                </div>
            </section>

        </div>
    </form>

</div><!-- .page-content -->

<script>
(function () {
    const inputArq  = document.getElementById('LogoArquivo');
    const inputB64  = document.getElementById('LogoBase64');
    const inputRem  = document.getElementById('LogoRemover');
    const preview   = document.getElementById('previewLogo');
    const avatar    = document.getElementById('mcAvatar');
    const iniciais  = document.getElementById('mcIniciais');
    const status    = document.getElementById('mcLogoStatus');
    const btnRem    = document.getElementById('btnRemoverLogo');
    const drop      = document.getElementById('mcDrop');

    function carregar(file) {
        if (!file) return;
        if (!file.type.startsWith('image/')) { alert('Selecione um arquivo de imagem válido.'); inputArq.value = ''; return; }
        if (file.size > 2 * 1024 * 1024) { alert('A imagem deve ter no máximo 2 MB.'); inputArq.value = ''; return; }
        const reader = new FileReader();
        reader.onload = function (ev) {
            inputB64.value = ev.target.result;
            inputRem.value = '';
            preview.src = ev.target.result;
            preview.style.display = 'block';
            if (iniciais) iniciais.style.display = 'none';
            avatar.classList.add('has-logo');
            status.innerHTML = '<i class="fa-solid fa-circle-check"></i> Nova logo selecionada — clique em Salvar';
            btnRem.style.display = '';
        };
        reader.readAsDataURL(file);
    }
    inputArq.addEventListener('change', function (e) { carregar(e.target.files[0]); });
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
    drop.addEventListener('drop', function (e) { carregar(e.dataTransfer.files[0]); });

    btnRem.addEventListener('click', function () {
        inputB64.value = ''; inputRem.value = '1'; inputArq.value = '';
        preview.removeAttribute('src'); preview.style.display = 'none';
        if (iniciais) iniciais.style.display = '';
        avatar.classList.remove('has-logo');
        status.innerHTML = '<i class="fa-regular fa-circle"></i> A logo será removida ao salvar';
        btnRem.style.display = 'none';
    });

    const ufInput = document.getElementById('UF');
    ufInput?.addEventListener('input', function () {
        this.value = this.value.toUpperCase().replace(/[^A-Z]/g, '').slice(0, 2);
    });

    /* CEP: máscara + preenchimento automático (ViaCEP) */
    const cep = document.getElementById('CEP');
    cep?.addEventListener('input', function () {
        let v = this.value.replace(/\D/g, '').slice(0, 8);
        if (v.length > 5) v = v.slice(0, 5) + '-' + v.slice(5);
        this.value = v;
        if (v.replace('-', '').length === 8) buscarCep(v.replace('-', ''));
    });
    function buscarCep(n) {
        fetch('https://viacep.com.br/ws/' + n + '/json/').then(r => r.json()).then(function (d) {
            if (!d || d.erro) return;
            const set = (id, val) => { const el = document.getElementById(id); if (el && val && !el.value) el.value = val; };
            set('Rua', d.logradouro); set('Bairro', d.bairro); set('Cidade', d.localidade); set('UF', d.uf);
            document.getElementById('NumeroEndereco')?.focus();
        }).catch(function () {});
    }
})();
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>

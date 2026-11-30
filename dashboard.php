<?php
require_once 'config.php';
checkAuth();

// Ativar exibição de erros para debug
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ============================================
// 1. CRÉDITOS DISPONÍVEIS POR CERTIFICAÇÃO E PRODUTO
// ============================================

$creditos_detalhados = $link->query("
    SELECT 
        c.CertID,
        c.Tipo,
        COALESCE(SUM(cr.MadeiraCertDisponivel), 0) as MadeiraCert,
        COALESCE(SUM(cr.SerrimCertDisponivel), 0) as SerrimCert,
        COALESCE(SUM(cr.EstilhaCertDisponivel), 0) as EstilhaCert,
        COALESCE(SUM(cr.CascaCertDisponivel), 0) as CascaCert,
        COALESCE(SUM(cr.MadeiraContDisponivel), 0) as MadeiraCont,
        COALESCE(SUM(cr.SerrimContDisponivel), 0) as SerrimCont,
        COALESCE(SUM(cr.EstilhaContDisponivel), 0) as EstilhaCont,
        COALESCE(SUM(cr.CascaContDisponivel), 0) as CascaCont
    FROM tblcreditos cr
    JOIN tblcertificacao c ON c.CertID = cr.CertID
    WHERE cr.DataValidade >= CURDATE()
    GROUP BY c.CertID, c.Tipo
    ORDER BY c.CertID
");

// ============================================
// 2. VENDAS - RESUMO POR PRODUTO E CERTIFICAÇÃO (últimos 7 dias)
// ============================================

$vendas_resumo_fsc = $link->query("
    SELECT 
        p.Nome as Produto,
        COALESCE(SUM(v.Volume), 0) as VolumeTotal,
        COUNT(*) as QuantidadeVendas,
        COALESCE(SUM(v.Volume * (v.Alegacao / 100)), 0) as VolumeCertificado,
        COALESCE(SUM(v.Volume * (1 - v.Alegacao / 100)), 0) as VolumeControlado
    FROM tblvendas v
    JOIN tblprodutos p ON p.ProdutoID = v.ProdutoID
    JOIN tblcertificacao c ON c.CertID = v.CertID
    WHERE v.DataVenda >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    AND c.Tipo = 'FSC'
    GROUP BY p.ProdutoID, p.Nome
    ORDER BY VolumeTotal DESC
");

$vendas_resumo_pefc = $link->query("
    SELECT 
        p.Nome as Produto,
        COALESCE(SUM(v.Volume), 0) as VolumeTotal,
        COUNT(*) as QuantidadeVendas,
        COALESCE(SUM(v.Volume * (v.Alegacao / 100)), 0) as VolumeCertificado,
        COALESCE(SUM(v.Volume * (1 - v.Alegacao / 100)), 0) as VolumeControlado
    FROM tblvendas v
    JOIN tblprodutos p ON p.ProdutoID = v.ProdutoID
    JOIN tblcertificacao c ON c.CertID = v.CertID
    WHERE v.DataVenda >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    AND c.Tipo = 'PEFC'
    GROUP BY p.ProdutoID, p.Nome
    ORDER BY VolumeTotal DESC
");

// ============================================
// 3. VENDAS - DETALHE POR CERTIFICAÇÃO (últimos 7 dias)
// ============================================

$vendas_detalhe_fsc = $link->query("
    SELECT 
        v.DataVenda,
        v.Alegacao,
        p.Nome as Produto,
        v.Volume,
        (v.Volume * (v.Alegacao / 100)) as VolumeCertificado,
        (v.Volume * (1 - v.Alegacao / 100)) as VolumeControlado,
        v.guia,
        cl.Nome as Cliente
    FROM tblvendas v
    JOIN tblcertificacao c ON c.CertID = v.CertID
    JOIN tblprodutos p ON p.ProdutoID = v.ProdutoID
    LEFT JOIN tblclientes cl ON cl.ClienteID = v.Cliente
    WHERE v.DataVenda >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    AND c.Tipo = 'FSC'
    AND v.Estado != 0
    ORDER BY v.DataVenda DESC, v.VendaID DESC
");

$vendas_detalhe_pefc = $link->query("
    SELECT 
        v.DataVenda,
        v.Alegacao,
        p.Nome as Produto,
        v.Volume,
        (v.Volume * (v.Alegacao / 100)) as VolumeCertificado,
        (v.Volume * (1 - v.Alegacao / 100)) as VolumeControlado,
        v.guia,
        cl.Nome as Cliente
    FROM tblvendas v
    JOIN tblcertificacao c ON c.CertID = v.CertID
    JOIN tblprodutos p ON p.ProdutoID = v.ProdutoID
    LEFT JOIN tblclientes cl ON cl.ClienteID = v.Cliente
    WHERE v.DataVenda >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    AND c.Tipo = 'PEFC'
    AND v.Estado != 0
    ORDER BY v.DataVenda DESC, v.VendaID DESC
");

// ============================================
// 4. CRÉDITOS A EXPIRAR - AGRUPADOS POR DIAS (CERTIFICADOS + CONTROLADOS)
// ============================================

$creditos_expiram = $link->query("
    SELECT 
        c.Tipo as Certificacao,
        DATEDIFF(cr.DataValidade, CURDATE()) as DiasRestantes,
        -- Certificados
        SUM(cr.MadeiraCertDisponivel) as MadeiraCert,
        SUM(cr.SerrimCertDisponivel) as SerrimCert,
        SUM(cr.EstilhaCertDisponivel) as EstilhaCert,
        SUM(cr.CascaCertDisponivel) as CascaCert,
        -- Controlados
        SUM(cr.MadeiraContDisponivel) as MadeiraCont,
        SUM(cr.SerrimContDisponivel) as SerrimCont,
        SUM(cr.EstilhaContDisponivel) as EstilhaCont,
        SUM(cr.CascaContDisponivel) as CascaCont
    FROM tblcreditos cr
    JOIN tblcertificacao c ON c.CertID = cr.CertID
    WHERE cr.DataValidade >= CURDATE() 
      AND cr.DataValidade <= DATE_ADD(CURDATE(), INTERVAL 60 DAY)
    GROUP BY c.Tipo, DATEDIFF(cr.DataValidade, CURDATE())
    ORDER BY DiasRestantes ASC
");
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <title>Créditos FSC e PEFC</title>
    <?php include 'header.php'; ?>
    <style>
        
        /* Cards de Créditos */
        .cert-logo {
            width: 40px;
            height: auto;
            vertical-align: middle;
        }

        .credito-card {
            background: var(--superficie);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            border-left: 4px solid;
        }
        .credito-card.fsc { border-left-color: #2d6a4f; }
        .credito-card.pefc { border-left-color: #1b4332; }
        
        .credito-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--texto);
        }
        .credito-title i {
            margin-right: 10px;
        }
        .credito-title.fsc i { color: #2d6a4f; }
        .credito-title.pefc i { color: #1b4332; }
        
        .produtos-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }
        
        .produto-card {
            background: var(--superficie-2);
            border-radius: 12px;
            padding: 12px;
            text-align: center;
            transition: transform 0.2s;
        }
        .produto-card:hover {
            transform: translateY(-2px);
        }
        .produto-nome {
            font-size: 0.85rem;
            color: var(--texto-suave);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }
        .produto-valor-cert {
            font-size: 1.3rem;
            font-weight: bold;
            color: #2d6a4f;
        }
        .produto-valor-cont {
            font-size: 0.9rem;
            color: #e67e22;
            margin-top: 5px;
        }
        .produto-label {
            font-size: 0.7rem;
            color: #adb5bd;
        }
        
        /* Tabelas */
        .table-container {
            background: var(--superficie);
            border-radius: 15px;
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }
        .table-container h6 {
            margin-bottom: 15px;
            color: var(--texto);
            font-weight: 600;
        }
        .badge-fsc {
            background-color: #2d6a4f;
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
        }
        .badge-pefc {
            background-color: #1b4332;
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
        }
        .badge-expiring {
            background-color: #ffc107;
            color: #856404;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
        }
        .badge-critical {
            background-color: #dc3545;
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
        }
        
        /* Tabelas lado a lado */
        .tables-wrapper {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
        .table-wrapper {
            flex: 1;
            min-width: 300px;
        }
        
        /* Estilo para valores Cert/Cont na mesma linha */
        .cert-cont-value {
            white-space: nowrap;
        }
        .cert-value {
            color: #2d6a4f;
            font-weight: 500;
        }
        .cont-value {
            color: #e67e22;
        }
        .separator {
            color: var(--texto-suave);
            margin: 0 2px;
        }
        
        /* Progress bar */
        .progress {
            background-color: var(--superficie-2);
            border-radius: 10px;
        }
        
        @media (max-width: 768px) {
            .produtos-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .tables-wrapper {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
<?php include 'menu.php'; ?>

<div class="container-fluid">
    
    <!-- Título -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2><i class="fas fa-chart-line"></i> Créditos FSC e PEFC</h2>
            <p class="text-muted small">Créditos disponíveis e movimentos recentes</p>
        </div>
        <div class="text-muted small">
            <i class="fas fa-calendar-alt"></i> <?= date('d/m/Y H:i:s') ?>
        </div>
    </div>

    <!-- Cards de Créditos por Certificação -->
    <div class="row mb-4">
        <?php if ($creditos_detalhados && $creditos_detalhados->num_rows > 0):
            while($c = $creditos_detalhados->fetch_assoc()): 
                $cert_class = ($c['CertID'] == 2) ? 'fsc' : 'pefc';
                $cert_logo = ($c['CertID'] == 2) ? 'FSC_Logo.svg' : 'PEFC_Logo.svg';
        ?>
        <div class="col-md-6">
            <div class="credito-card <?= $cert_class ?>">
                <div class="credito-title <?= $cert_class ?>">
                    <img src='img/<?= $cert_logo ?>'
                        alt="<?php echo strtoupper($cert_class); ?> logo" 
                        class="cert-logo">
                </div>
                
                <div class="produtos-grid">
                    <!-- Madeira -->
                    <div class="produto-card">
                        <div class="produto-nome"><i class="fas fa-tree"></i> Madeira</div>
                        <div class="produto-valor-cert"><?= number_format($c['MadeiraCert'], 3, ',', '.') ?> m³</div>
                        <div class="produto-valor-cont">+ <?= number_format($c['MadeiraCont'], 3, ',', '.') ?> m³</div>
                        <div class="produto-label">certificado / controlado</div>
                    </div>
                    
                    <!-- Serrim -->
                    <div class="produto-card">
                        <div class="produto-nome"><i class="fas fa-cube"></i> Serrim</div>
                        <div class="produto-valor-cert"><?= number_format($c['SerrimCert'], 3, ',', '.') ?> m³</div>
                        <div class="produto-valor-cont">+ <?= number_format($c['SerrimCont'], 3, ',', '.') ?> m³</div>
                        <div class="produto-label">certificado / controlado</div>
                    </div>
                    
                    <!-- Estilha -->
                    <div class="produto-card">
                        <div class="produto-nome"><i class="fas fa-gripfire"></i> Estilha</div>
                        <div class="produto-valor-cert"><?= number_format($c['EstilhaCert'], 3, ',', '.') ?> m³</div>
                        <div class="produto-valor-cont">+ <?= number_format($c['EstilhaCont'], 3, ',', '.') ?> m³</div>
                        <div class="produto-label">certificado / controlado</div>
                    </div>
                    
                    <!-- Casca -->
                    <div class="produto-card">
                        <div class="produto-nome"><i class="fas fa-layer-group"></i> Casca</div>
                        <div class="produto-valor-cert"><?= number_format($c['CascaCert'], 3, ',', '.') ?> m³</div>
                        <div class="produto-valor-cont">+ <?= number_format($c['CascaCont'], 3, ',', '.') ?> m³</div>
                        <div class="produto-label">certificado / controlado</div>
                    </div>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
        <?php else: ?>
        <div class="col-12">
            <div class="alert alert-info text-center">
                <i class="fas fa-info-circle"></i> Nenhum crédito disponível no momento.
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Vendas por Produto - Separado por Certificação -->
    <div class="table-container">
        <h6><i class="fas fa-chart-bar"></i> Vendas por Produto - Últimos 7 Dias</h6>
        
        <div class="tables-wrapper">
            <!-- Tabela FSC -->
            <div class="table-wrapper">
                <div class="text-center mb-2">
                    <span class="badge-fsc">FSC</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm">
                        <thead class="table-light">
                            <tr>
                                <th>Produto</th>
                                <th class="text-end">Vendas</th>
                                <th class="text-end">Certificado</th>
                                <th class="text-end">Controlado</th>
                                <th class="text-center">% Cert</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($vendas_resumo_fsc && $vendas_resumo_fsc->num_rows > 0): ?>
                                <?php while($v = $vendas_resumo_fsc->fetch_assoc()): 
                                    $percent_cert = $v['VolumeTotal'] > 0 ? ($v['VolumeCertificado'] / $v['VolumeTotal']) * 100 : 0;
                                ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($v['Produto']) ?></strong></td>
                                    <td class="text-end"><?= $v['QuantidadeVendas'] ?></td>
                                    <td class="text-end text-success"><?= number_format($v['VolumeCertificado'], 3, ',', '.') ?> m³</td>
                                    <td class="text-end text-warning"><?= number_format($v['VolumeControlado'], 3, ',', '.') ?> m³</td>
                                    <td class="text-center">
                                        <div class="progress" style="height: 5px; width: 60px; margin: 0 auto;">
                                            <div class="progress-bar bg-success" style="width: <?= $percent_cert ?>%"></div>
                                        </div>
                                        <small><?= number_format($percent_cert, 1) ?>%</small>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-3">
                                        <i class="fas fa-chart-line"></i> Nenhuma venda FSC nos últimos 7 dias
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Tabela PEFC -->
            <div class="table-wrapper">
                <div class="text-center mb-2">
                    <span class="badge-pefc">PEFC</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm">
                        <thead class="table-light">
                            <tr>
                                <th>Produto</th>
                                <th class="text-end">Vendas</th>
                                <th class="text-end">Certificado</th>
                                <th class="text-end">Controlado</th>
                                <th class="text-center">% Cert</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($vendas_resumo_pefc && $vendas_resumo_pefc->num_rows > 0): ?>
                                <?php while($v = $vendas_resumo_pefc->fetch_assoc()): 
                                    $percent_cert = $v['VolumeTotal'] > 0 ? ($v['VolumeCertificado'] / $v['VolumeTotal']) * 100 : 0;
                                ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($v['Produto']) ?></strong></td>
                                    <td class="text-end"><?= $v['QuantidadeVendas'] ?></td>
                                    <td class="text-end text-success"><?= number_format($v['VolumeCertificado'], 3, ',', '.') ?> m³</td>
                                    <td class="text-end text-warning"><?= number_format($v['VolumeControlado'], 3, ',', '.') ?> m³</td>
                                    <td class="text-center">
                                        <div class="progress" style="height: 5px; width: 60px; margin: 0 auto;">
                                            <div class="progress-bar bg-success" style="width: <?= $percent_cert ?>%"></div>
                                        </div>
                                        <small><?= number_format($percent_cert, 1) ?>%</small>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-3">
                                        <i class="fas fa-chart-line"></i> Nenhuma venda PEFC nos últimos 7 dias
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Detalhe de Vendas - Separado por Certificação -->
    <div class="table-container">
        <h6><i class="fas fa-list-alt"></i> Detalhe de Vendas - Últimos 7 Dias</h6>
        
        <div class="tables-wrapper">
            <!-- Tabela FSC -->
            <div class="table-wrapper">
                <div class="text-center mb-2">
                    <span class="badge-fsc">FSC</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>Data</th>
                                <th>Cliente</th>
                                <th>Produto</th>
                                <th class="text-end">Alegação</th>
                                <th class="text-end">Certificado</th>
                                <th class="text-end">Controlado</th>
                                <th>Guia</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($vendas_detalhe_fsc && $vendas_detalhe_fsc->num_rows > 0): ?>
                                <?php while($v = $vendas_detalhe_fsc->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($v['DataVenda'])) ?></td>
                                    <td><?= htmlspecialchars($v['Cliente'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($v['Produto']) ?></td>
                                    <td class="text-end"><?= $v['Alegacao'] ?>%</td>
                                    <td class="text-end text-success"><?= number_format($v['VolumeCertificado'], 3, ',', '.') ?> m³</td>
                                    <td class="text-end text-warning"><?= number_format($v['VolumeControlado'], 3, ',', '.') ?> m³</td>
                                    <td><?= htmlspecialchars($v['guia'] ?? '-') ?></td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-3">
                                        <i class="fas fa-list-alt"></i> Nenhuma venda FSC registrada nos últimos 7 dias
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Tabela PEFC -->
            <div class="table-wrapper">
                <div class="text-center mb-2">
                    <span class="badge-pefc">PEFC</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>Data</th>
                                <th>Cliente</th>
                                <th>Produto</th>
                                <th class="text-end">Alegação</th>
                                <th class="text-end">Certificado</th>
                                <th class="text-end">Controlado</th>
                                <th>Guia</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($vendas_detalhe_pefc && $vendas_detalhe_pefc->num_rows > 0): ?>
                                <?php while($v = $vendas_detalhe_pefc->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('d/m/Y', strtotime($v['DataVenda'])) ?></td>
                                    <td><?= htmlspecialchars($v['Cliente'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars($v['Produto']) ?></td>
                                    <td class="text-end"><?= $v['Alegacao'] ?>%</td>
                                    <td class="text-end text-success"><?= number_format($v['VolumeCertificado'], 3, ',', '.') ?> m³</td>
                                    <td class="text-end text-warning"><?= number_format($v['VolumeControlado'], 3, ',', '.') ?> m³</td>
                                    <td><?= htmlspecialchars($v['guia'] ?? '-') ?></td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-3">
                                        <i class="fas fa-list-alt"></i> Nenhuma venda PEFC registrada nos últimos 7 dias
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Créditos a Expirar - TABELAS LADO A LADO (CERT/CONT NA MESMA LINHA) -->
    <?php 
    if($creditos_expiram && $creditos_expiram->num_rows > 0):
        $fsc_days = [];
        $pefc_days = [];
        
        // Organizar dados por certificação
        while($exp = $creditos_expiram->fetch_assoc()) {
            // Verificar se todos os produtos têm zero (certificado e controlado)
            $has_credits = false;
            
            // Verificar cada tipo de produto
            if($exp['MadeiraCert'] > 0 || $exp['MadeiraCont'] > 0) $has_credits = true;
            if($exp['SerrimCert'] > 0 || $exp['SerrimCont'] > 0) $has_credits = true;
            if($exp['EstilhaCert'] > 0 || $exp['EstilhaCont'] > 0) $has_credits = true;
            if($exp['CascaCert'] > 0 || $exp['CascaCont'] > 0) $has_credits = true;
            
            // Só adicionar se houver algum crédito
            if($has_credits) {
                if($exp['Certificacao'] == 'FSC') {
                    $fsc_days[$exp['DiasRestantes']] = $exp;
                } else {
                    $pefc_days[$exp['DiasRestantes']] = $exp;
                }
            }
        }
    ?>

    <div class="table-container">
        <h6><i class="fas fa-clock text-warning"></i> Créditos a Expirar (próximos 60 dias)</h6>
        
        <div class="tables-wrapper">
            <!-- Tabela FSC -->
            <div class="table-wrapper">
                <div class="text-center mb-2">
                    <span class="badge-fsc">FSC</span>
                </div>
                <?php if(!empty($fsc_days)): ?>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered">
                        <thead class="table-light">
                            <tr>
                                <th>Dias</th>
                                <th class="text-center">Madeira</th>
                                <th class="text-center">Serrim</th>
                                <th class="text-center">Estilha</th>
                                <th class="text-center">Casca</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php ksort($fsc_days); ?>
                            <?php foreach($fsc_days as $dias => $exp): 
                                $badge_class = $dias <= 7 ? 'badge-critical' : ($dias <= 30 ? 'badge-expiring' : '');
                                $row_class = $dias <= 7 ? 'table-danger' : ($dias <= 30 ? 'table-warning' : '');
                            ?>
                            <tr class="<?= $row_class ?>">
                                <td><span class="<?= $badge_class ?>"><?= $dias ?>d</span></td>
                                <td class="text-center cert-cont-value">
                                    <?php if($exp['MadeiraCert'] > 0 || $exp['MadeiraCont'] > 0): ?>
                                        <span class="cert-value"><?= number_format($exp['MadeiraCert'], 2, ',', '.') ?></span>
                                        <span class="separator">/</span>
                                        <span class="cont-value"><?= number_format($exp['MadeiraCont'], 2, ',', '.') ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center cert-cont-value">
                                    <?php if($exp['SerrimCert'] > 0 || $exp['SerrimCont'] > 0): ?>
                                        <span class="cert-value"><?= number_format($exp['SerrimCert'], 2, ',', '.') ?></span>
                                        <span class="separator">/</span>
                                        <span class="cont-value"><?= number_format($exp['SerrimCont'], 2, ',', '.') ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center cert-cont-value">
                                    <?php if($exp['EstilhaCert'] > 0 || $exp['EstilhaCont'] > 0): ?>
                                        <span class="cert-value"><?= number_format($exp['EstilhaCert'], 2, ',', '.') ?></span>
                                        <span class="separator">/</span>
                                        <span class="cont-value"><?= number_format($exp['EstilhaCont'], 2, ',', '.') ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center cert-cont-value">
                                    <?php if($exp['CascaCert'] > 0 || $exp['CascaCont'] > 0): ?>
                                        <span class="cert-value"><?= number_format($exp['CascaCert'], 2, ',', '.') ?></span>
                                        <span class="separator">/</span>
                                        <span class="cont-value"><?= number_format($exp['CascaCont'], 2, ',', '.') ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="alert alert-success text-center small">
                    <i class="fas fa-check-circle"></i> Sem créditos FSC a expirar
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Tabela PEFC -->
            <div class="table-wrapper">
                <div class="text-center mb-2">
                    <span class="badge-pefc">PEFC</span>
                </div>
                <?php if(!empty($pefc_days)): ?>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered">
                        <thead class="table-light">
                            <tr>
                                <th>Dias</th>
                                <th class="text-center">Madeira</th>
                                <th class="text-center">Serrim</th>
                                <th class="text-center">Estilha</th>
                                <th class="text-center">Casca</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php ksort($pefc_days); ?>
                            <?php foreach($pefc_days as $dias => $exp): 
                                $badge_class = $dias <= 7 ? 'badge-critical' : ($dias <= 30 ? 'badge-expiring' : '');
                                $row_class = $dias <= 7 ? 'table-danger' : ($dias <= 30 ? 'table-warning' : '');
                            ?>
                            <tr class="<?= $row_class ?>">
                                <td><span class="<?= $badge_class ?>"><?= $dias ?>d</span></td>
                                <td class="text-center cert-cont-value">
                                    <?php if($exp['MadeiraCert'] > 0 || $exp['MadeiraCont'] > 0): ?>
                                        <span class="cert-value"><?= number_format($exp['MadeiraCert'], 2, ',', '.') ?></span>
                                        <span class="separator">/</span>
                                        <span class="cont-value"><?= number_format($exp['MadeiraCont'], 2, ',', '.') ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center cert-cont-value">
                                    <?php if($exp['SerrimCert'] > 0 || $exp['SerrimCont'] > 0): ?>
                                        <span class="cert-value"><?= number_format($exp['SerrimCert'], 2, ',', '.') ?></span>
                                        <span class="separator">/</span>
                                        <span class="cont-value"><?= number_format($exp['SerrimCont'], 2, ',', '.') ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center cert-cont-value">
                                    <?php if($exp['EstilhaCert'] > 0 || $exp['EstilhaCont'] > 0): ?>
                                        <span class="cert-value"><?= number_format($exp['EstilhaCert'], 2, ',', '.') ?></span>
                                        <span class="separator">/</span>
                                        <span class="cont-value"><?= number_format($exp['EstilhaCont'], 2, ',', '.') ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center cert-cont-value">
                                    <?php if($exp['CascaCert'] > 0 || $exp['CascaCont'] > 0): ?>
                                        <span class="cert-value"><?= number_format($exp['CascaCert'], 2, ',', '.') ?></span>
                                        <span class="separator">/</span>
                                        <span class="cont-value"><?= number_format($exp['CascaCont'], 2, ',', '.') ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="alert alert-success text-center small">
                    <i class="fas fa-check-circle"></i> Sem créditos PEFC a expirar
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php else: ?>
    <div class="table-container">
        <h6><i class="fas fa-clock text-warning"></i> Créditos a Expirar (próximos 60 dias)</h6>
        <div class="alert alert-success mb-0 text-center">
            <i class="fas fa-check-circle"></i> Nenhum crédito próximo do vencimento nos próximos 60 dias.
        </div>
    </div>
    <?php endif; ?>

</div>
</body>
</html>
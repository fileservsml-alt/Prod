<?php
require_once "config.php";
checkAuth();
?>
<!DOCTYPE html>
<html lang="pt">
    <script>
        function submitForm() {
            var form = document.createElement('form');
            form.method = 'post';
            form.action = 'generate_report.php';
            form.target = '_blank';
            
            // Add selected checkboxes
            var checkboxes = document.querySelectorAll('input[name="selected_rows[]"]:checked');
            checkboxes.forEach(function(checkbox) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'selected_rows[]';
                input.value = checkbox.value;
                form.appendChild(input);
            });
            
            // Add wood quality
            var qualInput = document.createElement('input');
            qualInput.type = 'hidden';
            qualInput.name = 'part_qual';
            qualInput.value = 'Primeira';
            form.appendChild(qualInput);
            
            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
            return false;
        }

        function toggleSelectAll(checkbox) {
            const group = checkbox.closest('.malote-group');
            const checkboxes = group.querySelectorAll('input[name="selected_rows[]"]');
            checkboxes.forEach(cb => cb.checked = checkbox.checked);
        }

        function toggleGroup(button) {
            const group = button.closest('.malote-group');
            const body = group.querySelector('.group-body');
            body.style.display = body.style.display === 'none' ? 'block' : 'none';
            button.classList.toggle('bi-caret-down-square');
            button.classList.toggle('bi-caret-up-square');
        }
    </script>
<body>
    <form onsubmit="return submitForm();">
        <?php
        $query = "SELECT * FROM tblmalotes 
                 WHERE Carga IS NULL AND Estado != 0 AND Part_qual = 1 
                 ORDER BY Part_length, Part_width, Part_thick, MaloteID ASC";
        $result = mysqli_query($link, $query);
        
        if ($result && mysqli_num_rows($result) > 0) {
            $groupedMalotes = [];
            
            while ($row = mysqli_fetch_assoc($result)) {
                $key = $row['Partsize'] . '|' . $row['Travsize'];
                if (!isset($groupedMalotes[$key])) {
                    $groupedMalotes[$key] = [];
                }
                $groupedMalotes[$key][] = $row;
            }
            
            foreach ($groupedMalotes as $key => $malotes) {
                list($partsize, $travsize) = explode('|', $key);
                $row_id = base64_encode(json_encode([
                    'Partsize' => $partsize,
                    'Travsize' => $travsize,
                    'num_rows' => count($malotes)
                ]));
                ?>
                <div class="col malote-group" style="margin-bottom: 20px; border: 1px solid #ddd; padding: 10px;">
                    <div class="col group-header d-flex align-items-start gap-2 text-start">
                        <div class="d-flex align-items-start gap-2">
                            <input type="checkbox" class="select-all align-text-top" 
                                   onclick="toggleSelectAll(this)" 
                                   data-group-id="<?php echo htmlspecialchars($row_id); ?>">
                            Sel. <?php echo count($malotes); ?>
                            <div class="group-details">
                                <div><b>Medida:</b> <?php echo htmlspecialchars($partsize); ?></div>
                                <?php if ($travsize > 0): ?>
                                    <div><b>Trav.:</b> <?php echo htmlspecialchars($travsize); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-toggle bi bi-caret-down-square ms-auto align-text-top" 
                                onclick="toggleGroup(this)"></button>
                    </div>
                    <div class="col group-body" style="display:none;">
                        <table class="table table-striped table-bordered table-hover">
                            <thead>
                                <tr>
                                    <th class="text-center">Selec.</th>
                                    <th class="text-center">Passaporte</th>
                                    <th class="text-center">Madeira</th>
                                    <th class="text-center">Travamentos</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($malotes as $malote): 
                                    $malote_id = base64_encode(json_encode($malote));
                                ?>
                                    <tr>
                                        <td class="text-center">
                                            <input type="checkbox" name="selected_rows[]" 
                                                   value="<?php echo htmlspecialchars($malote_id); ?>">
                                        </td>
                                        <td class="text-center">
                                            <?php echo $malote['Passaporte'] == 0 ? '' : htmlspecialchars($malote['Passaporte']); ?>
                                        </td>
                                        <td class="text-center"><?php echo htmlspecialchars($malote['Partsize']); ?></td>
                                        <td class="text-center">
                                            <?php echo $malote['Travsize'] > 0 ? htmlspecialchars($malote['Travsize']) : ''; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php
            }
        } else {
            echo "<div class='alert alert-info'>No data available</div>";
        }
        ?>
        <button type="submit" class="btn btn-primary" name="part_qual" value="Primeira">
            Gerar Relatório Madeira de Primeira
        </button>
    </form>
</body>
</html>
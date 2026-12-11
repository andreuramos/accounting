<!DOCTYPE html>
<html lang="<?= $language ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $this->e($text['invoice']) ?> <?= $invoiceNumber ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
        }

        .invoice-container {
            max-width: 800px;
            margin: 0 auto;
            border: 1px solid #ccc;
            padding: 20px;
            background-color: #f9f9f9;
        }

        .header {
            display: inline-block;
            margin-bottom: 30px;
            width: 100%;
        }

        .header .logo {
            max-width: 250px;
            float: left;
        }

        .header .invoice-info {
            text-align: right;
            float: right;
        }

        .details {
            width: 100%;
            margin-bottom: 20px;
            margin-top: 20%;
            vertical-align: top;
        }

        .details .emitter, .details .receiver {
            width: 50%;
            box-sizing: border-box; /* Prevents overflow */
        }

        .details .emitter p, .details .receiver p {
            margin: 5px 0; /* Reduces spacing between lines */
        }

        .details-content {
            margin-right: 15px;
            margin-left: 15px;
        }

        .invoice-lines {
            margin-bottom: 20px;
        }

        .invoice-lines table {
            width: 100%;
            border-collapse: collapse;
        }

        .invoice-lines th, .invoice-lines td {
            border: 1px solid #ccc;
            padding: 8px;
            text-align: left;
        }

        .invoice-lines th {
            background-color: #f1f1f1;
        }

        .totals {
            text-align: right;
            margin-top: 20px;
        }

        .footer {
            text-align: center;
            margin-top: 20px;
            font-size: 0.9em;
            color: #555;
        }
    </style>
</head>
<body>
<div class="invoice-container">
    <!-- Header -->
    <div class="header">
        <div class="logo">
            <?php if ($logo) : ?>
                <img src="<?= $logo ?>" alt="<?= $this->e($emitter['tax_name']) ?>"
                     style="max-width: 100%; height: auto;">
            <?php endif ?>
        </div>
        <div class="invoice-info">
            <h1><?= $this->e(mb_strtoupper($text['invoice'])) ?></h1>
            <p><strong><?= $this->e($text['number']) ?>:</strong> <?= $invoiceNumber ?></p>
            <p><strong><?= $this->e($text['date']) ?>:</strong> <?= $date ?></p>
        </div>
    </div>

    <!-- Emitter and Receiver Details -->
    <div class="details">
        <table>
            <tr>
                <td class="emitter">
                    <div class="details-content">
                        <h2><?= $this->e($text['emitter']) ?></h2>
                        <p><strong><?= $this->e($text['name']) ?>:</strong> <?= $emitter['tax_name'] ?></p>
                        <p><strong><?= $this->e($text['tax_number']) ?>:</strong> <?= $emitter['tax_id'] ?></p>
                        <p><strong><?= $this->e($text['address']) ?>:</strong> <?= $emitter['address'] ?></p>
                    </div>
                </td>
                <!--<td></td>  Spacer column -->
                <td class="receiver">
                    <div class="details-content">
                        <h2><?= $this->e($text['receiver']) ?></h2>
                        <p><strong><?= $this->e($text['name']) ?>:</strong> <?= $receiver['tax_name'] ?></p>
                        <p><strong><?= $this->e($text['tax_number']) ?>:</strong> <?= $receiver['tax_id'] ?></p>
                        <p><strong><?= $this->e($text['address']) ?>:</strong> <?= $receiver['address'] ?></p>
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <!-- Invoice Lines -->
    <div class="invoice-lines">
        <table>
            <thead>
            <tr>
                <th><?= $this->e($text['concept']) ?></th>
                <th><?= $this->e($text['unit_price']) ?></th>
                <th><?= $this->e($text['quantity']) ?></th>
                <th><?= $this->e($text['vat']) ?> (%)</th>
                <?php if ($hasEquivalenceSurcharge) : ?>
                    <th><?= $this->e($text['surcharge_short']) ?> (%)</th>
                <?php endif ?>
                <th><?= $this->e($text['subtotal']) ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($lines as $line) : ?>
                <tr>
                    <td><?= $line['concept'] ?></td>
                    <td><?= $line['price'] ?></td>
                    <td><?= $line['quantity'] ?></td>
                    <td><?= $line['vat_percent'] ?></td>
                    <?php if ($hasEquivalenceSurcharge) : ?>
                        <td><?= $line['equivalence_surcharge_percent'] ?></td>
                    <?php endif ?>
                    <td><?= $line['line_total'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Totals -->
    <div class="totals">
        <p><strong><?= $this->e($text['base']) ?>:</strong> <?= $baseAmount ?></p>
        <p><strong><?= $this->e($text['vat']) ?>:</strong> <?= $vatAmount ?></p>
        <?php if ($hasEquivalenceSurcharge) : ?>
            <p><strong><?= $this->e($text['surcharge']) ?>:</strong> <?= $equivalenceSurchargeAmount ?></p>
        <?php endif ?>
        <p><strong><?= $this->e($text['total']) ?>:</strong> <?= $totalAmount ?></p>
    </div>

    <?php if ($iban) : ?>
        <div class="footer">
            <p><?= $this->e($text['payment']) ?>: <?= $this->e($iban) ?></p>
        </div>
    <?php endif ?>
</div>
</body>
</html>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $report['title'] }}</title>
  <style>
    @page { size: A4 landscape; margin: 12mm; }
    body { font-family: Arial, sans-serif; font-size: 12px; color: #212529; margin: 16px; }
    h1 { font-size: 20px; margin: 0 0 8px; }
    .bar { margin-bottom: 12px; display: flex; gap: 8px; }
    .bar button { padding: 6px 12px; cursor: pointer; }
    .header { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0 28px; margin-bottom: 12px; }
    .header div div { margin-bottom: 2px; }
    .header span { color: #6c757d; }
    .notes { margin-top: 8px; color: #6c757d; font-size: 11px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #adb5bd; padding: 5px 8px; text-align: left; }
    th { background: #e9ecef; }
    .right { text-align: right; }
    tfoot td { font-weight: bold; background: #f8f9fa; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    @media print { .bar { display: none; } }
  </style>
</head>
<body>
  <div class="bar">
    <button type="button" onclick="window.print()">Print / Save as PDF</button>
    <button type="button" id="download-image">Download image</button>
  </div>

  <h1>{{ $report['title'] }}</h1>
  <div class="header">
    @foreach ($report['header'] as $column)
      <div>
        @foreach ($column as [$label, $value])
          <div><span>{{ $label }}:</span> {{ $value }}</div>
        @endforeach
      </div>
    @endforeach
  </div>

  <table>
    <thead>
      <tr>
        @foreach ($report['columns'] as $column)
          <th @class(['right' => $column['right']])>{{ $column['label'] }}</th>
        @endforeach
      </tr>
    </thead>
    <tbody>
      @forelse ($report['rows'] as $row)
        <tr>
          @foreach ($report['columns'] as $column)
            <td @class(['right' => $column['right']])>{{ $row[$column['key']] }}</td>
          @endforeach
        </tr>
      @empty
        <tr><td colspan="{{ count($report['columns']) }}">Nothing to show.</td></tr>
      @endforelse
    </tbody>
    @if (count($report['rows']))
      <tfoot>
        <tr>
          @foreach ($report['columns'] as $column)
            <td @class(['right' => $column['right']])>{{ $report['totals'][$column['key']] }}</td>
          @endforeach
        </tr>
      </tfoot>
    @endif
  </table>

  @foreach ($report['notes'] as $note)
    <div class="notes">{{ $note }}</div>
  @endforeach

  <script>
    // Draws the same table on a canvas and saves it as a PNG, so no image library is needed.
    const report = @json($report);

    document.getElementById('download-image').addEventListener('click', () => {
      const scale = 2, pad = 24, rowHeight = 30, font = '14px Arial', bold = 'bold 14px Arial';
      const measure = document.createElement('canvas').getContext('2d');
      const widths = report.columns.map((column) => {
        const cells = [column.label, ...report.rows.map((row) => row[column.key]), report.totals[column.key]];

        return Math.max(...cells.map((text) => { measure.font = bold; return measure.measureText(String(text)).width; })) + 24;
      });
      const tableWidth = widths.reduce((sum, width) => sum + width, 0);
      // The header is in three columns, as on the printed page, and a note sits under the table.
      const headerRows = Math.max(...report.header.map((column) => column.length));
      const headerHeight = 40 + headerRows * 20 + 12;
      const height = pad * 2 + headerHeight + rowHeight * (report.rows.length + 2) + report.notes.length * 22 + 8;
      const width = Math.max(tableWidth, 900) + pad * 2;
      const canvas = document.createElement('canvas');

      canvas.width = width * scale;
      canvas.height = height * scale;

      const ctx = canvas.getContext('2d');
      ctx.scale(scale, scale);
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, width, height);
      ctx.fillStyle = '#212529';
      ctx.textBaseline = 'middle';
      ctx.font = 'bold 20px Arial';
      ctx.fillText(report.title, pad, pad + 12);
      ctx.font = font;

      const columnWidth = (width - pad * 2) / 3;

      report.header.forEach((column, columnIndex) => column.forEach(([label, value], line) => {
        const x = pad + columnIndex * columnWidth;
        const y = pad + 40 + line * 20;

        ctx.fillStyle = '#6c757d';
        ctx.fillText(label + ':', x, y);
        ctx.fillStyle = '#212529';
        ctx.fillText(value, x + ctx.measureText(label + ': ').width + 4, y);
      }));

      const drawRow = (cells, top, background, weight) => {
        let left = pad;

        cells.forEach((text, index) => {
          ctx.fillStyle = background;
          ctx.fillRect(left, top, widths[index], rowHeight);
          ctx.strokeStyle = '#adb5bd';
          ctx.strokeRect(left, top, widths[index], rowHeight);
          ctx.fillStyle = '#212529';
          ctx.font = weight;
          ctx.textAlign = report.columns[index].right ? 'right' : 'left';
          ctx.fillText(String(text), report.columns[index].right ? left + widths[index] - 10 : left + 10, top + rowHeight / 2);
          left += widths[index];
        });
        ctx.textAlign = 'left';
      };

      let top = pad + headerHeight;
      drawRow(report.columns.map((column) => column.label), top, '#e9ecef', bold);
      report.rows.forEach((row) => { top += rowHeight; drawRow(report.columns.map((column) => row[column.key]), top, '#ffffff', font); });
      top += rowHeight;
      drawRow(report.columns.map((column) => report.totals[column.key]), top, '#f8f9fa', bold);

      ctx.fillStyle = '#6c757d';
      ctx.font = '12px Arial';
      report.notes.forEach((note, index) => ctx.fillText(note, pad, top + rowHeight + 18 + index * 22));

      const link = document.createElement('a');
      link.download = @json($filename) + '.png';
      link.href = canvas.toDataURL('image/png');
      link.click();
    });
  </script>
</body>
</html>

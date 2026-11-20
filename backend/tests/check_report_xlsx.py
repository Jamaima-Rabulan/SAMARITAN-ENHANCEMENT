# Helper: validate exported report .xlsx files (sheets, Details row count, numeric peso cells). Usage: python check_report_xlsx.py /tmp/dl/*.xlsx
import sys
import openpyxl

PESO_HEADERS = {"Amount", "Incentive", "Collected", "Net", "Requested", "Approved", "Overdue amount", "Penalty", "Activation fee", "Balance"}
for path in sys.argv[1:]:
    wb = openpyxl.load_workbook(path)
    det = wb["Details"]
    head = [c.value for c in det[1]]
    rows = [r for r in det.iter_rows(min_row=2, values_only=True) if any(v not in (None, "") for v in r)]
    bad = []
    for i, h in enumerate(head):
        if h in PESO_HEADERS:
            for r in rows:
                if r[i] not in (None, "") and not isinstance(r[i], (int, float)):
                    bad.append((h, r[i]))
    s = wb["Summary"]
    print(path.split("/")[-1], "| sheets:", wb.sheetnames, "| details rows:", len(rows), "| non-numeric peso:", bad[:3],
          "| A1:", s["A1"].value, "| A2:", s["A2"].value, "| card B5:", s["B5"].value, s["B5"].number_format)

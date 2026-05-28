import re
import sys
import zipfile
from pathlib import Path
from xml.etree import ElementTree as ET


NS = {
    "w": "http://schemas.openxmlformats.org/wordprocessingml/2006/main",
}


def text_from_paragraph(paragraph):
    parts = []
    for node in paragraph.iter():
        if node.tag == f"{{{NS['w']}}}t" and node.text:
            parts.append(node.text)
        elif node.tag == f"{{{NS['w']}}}tab":
            parts.append("\t")
        elif node.tag == f"{{{NS['w']}}}br":
            parts.append("\n")
    return "".join(parts).strip()


def table_from_node(table):
    rows = []
    for row in table.findall(".//w:tr", NS):
        cells = []
        for cell in row.findall("./w:tc", NS):
            cell_text = " ".join(
                filter(None, (text_from_paragraph(p) for p in cell.findall(".//w:p", NS)))
            )
            cells.append(re.sub(r"\s+", " ", cell_text).strip())
        if any(cells):
            rows.append(" | ".join(cells))
    return "\n".join(rows)


def extract_docx(path):
    with zipfile.ZipFile(path) as archive:
        xml = archive.read("word/document.xml")
    root = ET.fromstring(xml)
    body = root.find("w:body", NS)
    output = []

    for child in body:
        if child.tag == f"{{{NS['w']}}}p":
            text = text_from_paragraph(child)
            if text:
                output.append(text)
        elif child.tag == f"{{{NS['w']}}}tbl":
            table = table_from_node(child)
            if table:
                output.append("[TABLE]\n" + table)

    return "\n\n".join(output)


if __name__ == "__main__":
    docx_path = Path(sys.argv[1])
    print(extract_docx(docx_path))

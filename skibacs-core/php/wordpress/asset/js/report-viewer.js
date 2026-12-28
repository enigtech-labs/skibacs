const tableCss = `
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            padding: 0;
            text-align: center;
        }
        h2 {
            margin-bottom: 10px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            border: 1px solid #ddd;
            padding: 10px;
            text-align: left;
        }
        th {
            background-color: #f4f4f4;
            font-size: 16px;
        }
        td {
            font-size: 14px;
        }
        tr:nth-child(even) {
            background-color: #f9f9f9;
        }
        tr:hover {
            background-color: #f1f1f1;
        }
        button {
            padding: 10px 15px;
            font-size: 16px;
            margin-top: 10px;
            cursor: pointer;
        }
    `;

/**
 * 📌 Show Formatted Json
 */
function showFormattedJson(jsonString) {
    let win = window.open("", "Extra Details", "width=600,height=400");

    // Create HTML template
    let html = `
        <html>
        <head>
            <title>Extra Details</title>
            <style>
                body { margin: 0; padding: 10px; font-family: monospace; }
                pre { white-space: pre-wrap; word-break: break-word; }
            </style>
        </head>
        <body>
            <pre id="content"></pre>
        </body>
        </html>
    `;

    // Overwrite window DOM without document.write
    win.document.documentElement.innerHTML = html;

    // Format JSON
    let formatted = "";
    try {
        formatted = JSON.stringify(JSON.parse(jsonString), null, 4);
    } catch (e) {
        formatted = jsonString;
    }

    // Inject content safely
    win.document.getElementById("content").textContent = formatted;
}



/**
 * 📌 Export Table Content
 */
function exportTableToCSV(tableId, filename) {
    let table = document.getElementById(tableId);
    if (!table) {
        console.error("Table not found: " + tableId);
        return;
    }

    let rows = Array.from(table.querySelectorAll("tr"), row => {
        let cols = Array.from(row.querySelectorAll("th, td"), col => {
            let value = col.innerText ?? col.textContent ?? "";
            // Keep spreadsheet applications from reading user data as formulas; numbers stay as they are.
            if (/^\s*[=+@-]/.test(value) && !/^\s*[+-]?[\d.,]+\s*$/.test(value)) {
                value = "'" + value;
            }
            return `"${value.replace(/"/g, '""')}"`;
        });
        return cols.join(",");
    });

    let csvContent = "\uFEFF" + rows.join("\r\n");
    let csvFile = new Blob([csvContent], { type: "text/csv;charset=utf-8;" });
    let downloadUrl = window.URL.createObjectURL(csvFile);
    let downloadLink = document.createElement("a");
    downloadLink.download = filename;
    downloadLink.href = downloadUrl;
    downloadLink.style.display = "none";

    document.body.appendChild(downloadLink);
    downloadLink.click();
    document.body.removeChild(downloadLink);
    window.setTimeout(() => window.URL.revokeObjectURL(downloadUrl), 1000);
}


function reloadPage() {
    location.reload();
}

function printTable() {
    let tableContent = document.querySelector(".table-container").innerHTML;

    // Open a new print window
    let newWindow = window.open("", "Print Table", "width=800,height=600");

    // Write the table content to the new window
    newWindow.document.write(`
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Print Table</title>
            <style>${tableCss}</style>
        </head>
        <body>
            <h2>Printed Table</h2>
            ${tableContent}
        </body>
        </html>
    `);

    // Close document before printing
    newWindow.document.close();

    // Wait for the content to load before printing
    setTimeout(() => {
        newWindow.print();
        setTimeout(() => newWindow.close(), 500); // 1000ms delay to allow printing to initiate
    }, 100);
}


/**
 * 📌 Email Table Content
 */
function emailTable(tableId) {
    let table = document.getElementById(tableId);
    if (!table) {
        console.error("Table not found: " + tableId);
        return;
    }

    let recipientEmail = "";
    // let recipientEmail = document.getElementById("email_recipient_input").value;
    // if (!recipientEmail) {
    //     alert("Please enter a valid email address.");
    //     return;
    // }

    // Convert table rows to an HTML string with inline styles
    let tableHtml = "<table border='1' cellspacing='0' cellpadding='5' " +
                    "style='width:100%; border-collapse:collapse; font-family:Arial, sans-serif; font-size:14px; text-align:left; border:1px solid #ddd;'>";

    let rows = table.querySelectorAll("tr");

    rows.forEach((row, rowIndex) => {
        tableHtml += "<tr>";

        let cols = row.querySelectorAll("th, td");
        cols.forEach(col => {
            let tag = rowIndex === 0 ? "th" : "td"; // Use <th> for the first row (headers)
            let bgColor = rowIndex === 0 ? "#f4f4f4" : rowIndex % 2 === 0 ? "#f9f9f9" : "#ffffff"; // Alternating row colors

            tableHtml += `<${tag} style="padding:10px; border:1px solid #ddd; background-color:${bgColor};">${col.innerText}</${tag}>`;
        });

        tableHtml += "</tr>";
    });

    tableHtml += "</table>";

    // Title & Subject
    let titleElement = document.getElementById("report-title");
    let title = titleElement ? titleElement.innerHTML : "Report";
    let subject = titleElement ? titleElement.innerText : "Report";

    // Build full HTML email content with inline styles
    let emailContent = `
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>${subject}</title>
        </head>
        <body style="font-family: Arial, sans-serif; margin: 20px; padding: 0; text-align: center;">

            <h2 style="margin-bottom: 10px;">${title}</h2>
            ${tableHtml}

        </body>
        </html>
    `;

    // Fill the hidden input with email content
    document.getElementById("email_recipient").value = recipientEmail;
    document.getElementById("email_content").value = emailContent;
    document.getElementById("email_subject").value = subject;

    // Click the submit button
    document.getElementById("email").click();
    alert("Email Request is Sent!");
}



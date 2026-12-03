"""Lee avisos DSN de Gmail y emite solo coincidencias CRI como JSON."""
import imaplib
import json
import os
import re
import ssl
from datetime import datetime, timedelta, timezone
from email import policy
from email.parser import BytesParser
from email.utils import parsedate_to_datetime


PARSER = BytesParser(policy=policy.default)
ID_CRI = re.compile(r"<cri-([a-f0-9]{64})@usach\.cl>")


def rebotes(mensaje, recibido):
    if (mensaje.get_content_type() != "multipart/report"
            or mensaje.get_param("report-type") != "delivery-status"):
        return []
    ids = set()
    for parte in mensaje.iter_parts():
        if parte.get_content_type() == "message/rfc822":
            for original in parte.get_payload():
                ids.update(ID_CRI.findall(str(original.get("Message-ID", ""))))
        elif parte.get_content_type() == "text/rfc822-headers":
            contenido = parte.get_payload(decode=True)
            if contenido:
                cabeceras = PARSER.parsebytes(contenido, headersonly=True)
                ids.update(ID_CRI.findall(str(cabeceras.get("Message-ID", ""))))
    if len(ids) != 1:
        return []
    identificador = ids.pop()
    salida = []
    for parte in mensaje.iter_parts():
        if parte.get_content_type() != "message/delivery-status":
            continue
        for destinatario in parte.get_payload():
            accion = str(destinatario.get("Action", "")).strip().lower()
            codigo = str(destinatario.get("Status", "")).strip()
            _, separador, correo = str(destinatario.get("Final-Recipient", "")).partition(";")
            correo = correo.strip().lower()
            if accion == "failed" and re.fullmatch(r"5\.[0-9]{1,3}\.[0-9]{1,3}", codigo) and separador and correo:
                salida.append({"id": identificador, "correo": correo, "codigo": codigo, "fecha": recibido})
    return salida


def exigir_ok(resultado):
    estado, datos = resultado
    if estado != "OK":
        raise RuntimeError("Gmail rechazó una operación IMAP.")
    return datos


def leer():
    clave = os.environ.get("USACH_REPRO_SMTP_PASSWORD")
    if not clave:
        raise RuntimeError("Falta la credencial institucional.")
    salida = []
    with imaplib.IMAP4_SSL("imap.gmail.com", 993, ssl_context=ssl.create_default_context(), timeout=30) as buzon:
        exigir_ok(buzon.login("agfcu@usach.cl", clave))
        carpetas = exigir_ok(buzon.list())
        todos = next((m.group(1) for fila in carpetas if isinstance(fila, bytes)
                      for m in [re.match(rb'^\([^)]*\\All(?:[ )])[^\r\n]*? "[^"]+" (.+)$', fila)]
                      if m), None)
        if todos is None:
            raise RuntimeError("Gmail no identificó la carpeta Todos.")
        exigir_ok(buzon.select(todos, readonly=True))
        desde = (datetime.now(timezone.utc) - timedelta(days=60)).strftime("%Y/%m/%d")
        consulta = '"after:' + desde + ' {from:mailer-daemon from:postmaster}"'
        uids = exigir_ok(buzon.uid("search", None, "X-GM-RAW", consulta))[0].split()
        for uid in uids:
            datos = exigir_ok(buzon.uid("fetch", uid, "(INTERNALDATE BODY.PEEK[])"))
            for parte in datos:
                if not isinstance(parte, tuple):
                    continue
                fecha = re.search(rb'INTERNALDATE "([^"]+)"', parte[0])
                if fecha is None:
                    continue
                recibido = parsedate_to_datetime(fecha.group(1).decode("ascii"))
                salida.extend(rebotes(PARSER.parsebytes(parte[1]),
                                      recibido.astimezone(timezone.utc).strftime("%Y-%m-%d %H:%M:%S +00:00")))
    return salida


if __name__ == "__main__":
    try:
        print(json.dumps(leer()))
    except (RuntimeError, imaplib.IMAP4.error, OSError, ValueError):
        raise SystemExit("No se pudieron leer los avisos de Gmail por IMAP.")

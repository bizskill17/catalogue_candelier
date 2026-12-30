"""Tries the FTP login once, so that a wrong Secret is named clearly. Never prints a value."""
import ftplib, os, re, ssl, sys
v = {k: os.environ.get(k, '') for k in ('FTP_SERVER', 'FTP_USERNAME', 'FTP_PASSWORD')}
bad = [k + ' has a space or a line break before or after it' for k in v if v[k] != v[k].strip()]
if re.search(r'[/:\s]', v['FTP_SERVER'].strip()): bad.append('FTP_SERVER must be only the IP or host name, without ftp://')
if not re.fullmatch(r'u\d+\.[a-z0-9.-]+', v['FTP_USERNAME'].strip()): bad.append('FTP_USERNAME does not look like u123456789.website.com')
for b in bad: print('::error::' + b)
context = ssl.create_default_context(); context.check_hostname = False; context.verify_mode = ssl.CERT_NONE   # Hostinger's certificate is not for the IP
try:
    f = ftplib.FTP_TLS(v['FTP_SERVER'].strip(), timeout=25, context=context)
    f.login(v['FTP_USERNAME'].strip(), v['FTP_PASSWORD'].strip())
    print('FTP login works.'); f.quit()
except ftplib.error_perm as e:
    print('::error::Hostinger refused the FTP login (%s). %s' % (str(e)[:3], 'Correct the Secret named above.' if bad else 'The form of FTP_SERVER and FTP_USERNAME is right, so check FTP_PASSWORD.')); sys.exit(1)
except (OSError, EOFError) as e:
    print('::warning::Hostinger did not answer this machine (%s). The upload will try from other machines.' % type(e).__name__)
sys.exit(1 if bad else 0)

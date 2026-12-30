"""Writes the database login from GitHub Secrets into a PHP file. Base64, so that any character in the password is safe."""
import base64, json, os, sys
login = {k: os.environ.get(v, '').strip('\r\n') for k, v in (('name', 'DB_NAME'), ('user', 'DB_USER'), ('password', 'DB_PASSWORD'))}
missing = [v for k, v in (('name', 'DB_NAME'), ('user', 'DB_USER'), ('password', 'DB_PASSWORD')) if not login[k]]
if missing:
    sys.exit('Missing Secret: ' + ', '.join(missing))
with open(sys.argv[1], 'w') as f:
    f.write("<?php\nreturn json_decode(base64_decode('%s'), true);\n" % base64.b64encode(json.dumps(login).encode()).decode())

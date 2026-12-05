#!/usr/bin/env python3
"""Sector Alarm one-shot bridge. Reads secrets from stdin; emits sanitized JSON."""
import json, sys, urllib.request, urllib.error, urllib.parse, re, math, hashlib, base64, time, secrets
from datetime import datetime, timezone
BASE='https://mypagesapi.sectoralarm.net'
class SectorError(Exception):
    def __init__(self, message, diagnostic=None):
        super().__init__(message)
        self.diagnostic = diagnostic


def _camera_http_diagnostic(method, path, duration_ms, status, headers=None, body=b'', *, failure=None):
    """Only public protocol metadata; never serialize headers, bodies, IDs or tokens.

    Response bodies can contain personal information; we inspect only top-level
    JSON *key names* (no values) and a small bounded response prefix.
    """
    headers = headers or {}
    content_type = (headers.get('Content-Type') or '').split(';', 1)[0].strip().lower()
    # Validate against a compact allowlist: avoid untrusted header content in logs.
    if not re.fullmatch(r'[a-z0-9.+-]+/[a-z0-9.+-]+', content_type):
        content_type = 'non précisé'
    result = {
        'trace': secrets.token_hex(4),
        'method': method,
        'endpoint': path,  # fixed, non-secret route (camera context only)
        'http_status': status,
        'duration_ms': max(0, int(duration_ms)),
        'content_type': content_type,
        'body_sample_bytes': len(body),
    }
    content_length = headers.get('Content-Length')
    if isinstance(content_length, str) and re.fullmatch(r'\d{1,12}', content_length):
        result['content_length'] = int(content_length)
    request_id = headers.get('X-Request-ID') or headers.get('X-Correlation-ID')
    if isinstance(request_id, str) and re.fullmatch(r'[A-Za-z0-9._-]{1,72}', request_id):
        result['server_request_id'] = request_id
    if failure:
        result['failure'] = failure
    if status in (405, 412):
        result['http_meaning'] = 'method_not_allowed' if status == 405 else 'precondition_failed'
    if 'json' in content_type and body:
        try:
            parsed = json.loads(body)
            if isinstance(parsed, dict):
                # We record structural names only, not the fields' values.
                result['json_fields'] = sorted(k[:48] for k in parsed.keys()
                                                if isinstance(k, str) and re.fullmatch(r'[A-Za-z][A-Za-z0-9_]{0,47}', k))[:16]
                result['response_shape'] = 'object'
            elif isinstance(parsed, list):
                result['response_shape'] = 'array'
            else:
                result['response_shape'] = 'scalar'
        except (ValueError, UnicodeDecodeError):
            result['response_shape'] = 'invalid_json_or_truncated'
    elif body:
        result['response_shape'] = 'non_json'
    else:
        result['response_shape'] = 'empty'
    return result


def http_message(code, context='api'):
    # The Sector Alarm API does not always distinguish an invalid PIN from a
    # denied operation. Preserve that uncertainty and the actual HTTP status.
    if context == 'alarm_action':
        labels = {
            400: 'PIN invalide',
            401: 'Session expirée',
            403: 'PIN ou accès refusé',
            404: 'Commande indisponible',
            408: 'Délai dépassé',
            409: 'Action impossible',
            423: 'Centrale verrouillée',
            429: 'Trop de tentatives',
        }
        label = labels.get(code, 'Commande refusée')
    elif context == 'camera_image' and code == 404:
        # 404 does not establish whether this route is absent, disabled for a
        # region/account or whether the requested camera has no such resource.
        # The request URL and identifiers are deliberately not logged.
        return 'Demande photo refusée (HTTP 404) sur /api/Panel/TakePicture'
    elif context == 'login' and code in (400, 401, 403):
        label = 'Compte ou mot de passe refusé'
    else:
        labels = {
            400: 'Requête refusée',
            401: 'Session expirée',
            403: 'Accès refusé',
            404: 'Fonction indisponible',
            408: 'Délai dépassé',
            409: 'Action impossible',
            423: 'Service verrouillé',
            429: 'Trop de tentatives',
        }
        label = labels.get(code, 'Erreur Sector Alarm')
    if code in (500, 502, 503, 504):
        label = 'Service indisponible'
    return '{} (HTTP {})'.format(label, code)

def request(path, token=None, payload=None, context='api', max_bytes=1024*1024):
    headers={'Accept':'application/json','User-Agent':'okhttp/5.1.0'}
    if token: headers['Authorization']='Bearer '+token
    if payload is not None: headers['Content-Type']='application/json'
    data=json.dumps(payload).encode() if payload is not None else None
    method='POST' if data is not None else 'GET'
    req=urllib.request.Request(BASE+path,data=data,headers=headers,method=method)
    started=time.monotonic()
    try:
        with urllib.request.urlopen(req,timeout=15) as response:
            body=response.read(max_bytes + 1)
            if len(body) > max_bytes: raise SectorError('Réponse API trop volumineuse')
            try: return json.loads(body) if body else {}
            except ValueError: return {'raw_response':True}
    except urllib.error.HTTPError as e:
        # Camera-only diagnostics: read at most 4096 bytes of the ERROR response
        # for structural inspection; NEVER persist or log the response body.
        diagnostic=None
        if context=='camera_image':
            try:
                error_body=e.read(4096)
            except (OSError, ValueError):
                error_body=b''
            diagnostic=_camera_http_diagnostic(method, path,
                (time.monotonic()-started)*1000, e.code, e.headers,
                error_body)
        raise SectorError(http_message(e.code, context), diagnostic) from None
    except (urllib.error.URLError, TimeoutError) as e:
        diagnostic=None
        if context=='camera_image':
            failure='timeout' if isinstance(e, TimeoutError) or isinstance(getattr(e,'reason',None), TimeoutError) else 'network'
            diagnostic=_camera_http_diagnostic(method,path,(time.monotonic()-started)*1000,None,failure=failure)
        raise SectorError('Réseau indisponible ou délai dépassé', diagnostic) from None


def camera_capture_request(panel_id, serial, token, timeout=80):
    """Confirmed web request 2026-11-23: GET Panel/TakePicture.

    Never log credentials, response bodies, images or complete query URL.
    Allow a long server wait (observed ~21 seconds). Single request, no retries.
    """
    route = '/api/Panel/TakePicture'
    query = urllib.parse.urlencode({'panelId': panel_id, 'deviceId': serial})
    headers = {
        'Accept': 'application/json, text/plain, */*',
        'Authorization': token,
        'Platform': 'mypage_web',
        'Version': '2.58.0',
        'User-Agent': 'sectoralarm-jeedom',
    }
    # The observed browser sends its raw Authorization JWT, while older
    # endpoints may accept Bearer. Use the same token established at login.
    req = urllib.request.Request(BASE + route + '?' + query,
                                 headers=headers, method='GET')
    started = time.monotonic()
    limit = 8 * 1024 * 1024
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            body = r.read(limit + 1)
            if len(body) > limit:
                raise SectorError('Réponse photographique trop volumineuse')
            diag = _camera_http_diagnostic('GET', route,
                      (time.monotonic() - started)*1000, r.status, r.headers,
                      b'')
            diag['response_bytes'] = len(body)
            label = ''
            if not body:
                diag['response_shape'] = 'empty'
                return {'ok': True, 'capture_accepted': True,
                        'diagnostic': diag}
            ctype = (r.headers.get('Content-Type') or '').lower()
            if ctype.startswith('image/jpeg') or ctype.startswith('image/png'):
                image = body
                diag['response_shape'] = 'image_binary'
            else:
                try:
                    decoded = json.loads(body)
                except (ValueError, UnicodeDecodeError):
                    raise SectorError('Réponse capture non JSON, sans image exploitable', diag)
                if isinstance(decoded, dict):
                    label = str(decoded.get('Label') or '')[:180]
                    diag['response_shape'] = 'object'
                    diag['json_fields'] = sorted(k for k in decoded if isinstance(k,str)
                        and re.fullmatch(r'[A-Za-z][A-Za-z0-9_]{0,47}',k))[:24]
                elif isinstance(decoded, list):
                    diag['response_shape'] = 'array'
                else:
                    diag['response_shape'] = 'scalar'
                image = _extract_camera_picture(decoded)
                if image is None:
                    return {'ok': True, 'capture_accepted': True,
                            'diagnostic': diag}
            if not 32 <= len(image) <= 5*1024*1024:
                raise SectorError('Taille de la photographie invalide',diag)
            if not (image.startswith(b'\xff\xd8\xff') and image.endswith(b'\xff\xd9')
                    or image.startswith(b'\x89PNG\r\n\x1a\n') and image[-8:-4] == b'IEND'):
                raise SectorError('Format photographique inattendu', diag)
            diag['image_received'] = True
            return {'ok': True, 'capture_accepted': True,
                    'image_base64': base64.b64encode(image).decode('ascii'),
                    'image_label': label, 'diagnostic': diag}
    except urllib.error.HTTPError as e:
        try: sample=e.read(4096)
        except (OSError,ValueError): sample=b''
        diag=_camera_http_diagnostic('GET',route,(time.monotonic()-started)*1000,
                 e.code,e.headers,sample)
        raise SectorError(http_message(e.code,'camera_capture'),diag) from None
    except (urllib.error.URLError,TimeoutError) as e:
        diag=_camera_http_diagnostic('GET',route,(time.monotonic()-started)*1000,
                   None, failure='timeout' if isinstance(e,TimeoutError) else 'network')
        raise SectorError('Capture : problème réseau ou délai dépassé',diag) from None


def _extract_camera_picture(obj, depth=0):
    """Only decode recognized picture fields. Avoid exposing arbitrary JSON."""
    if depth>3: return None
    if isinstance(obj,dict):
        for key in ('ImageData','imageData','Image','image','Picture','picture',
                    'Photo','photo','Base64','base64','Data','data','Result','result'):
            if key in obj:
                result=_extract_camera_picture(obj[key],depth+1)
                if result is not None: return result
    elif isinstance(obj,list):
        for item in obj[:3]:
            result=_extract_camera_picture(item,depth+1)
            if result is not None: return result
    elif isinstance(obj,str) and 40 <= len(obj) <= 7*1024*1024:
        raw=obj.strip()
        if raw.lower().startswith('data:image/jpeg;base64,') or raw.lower().startswith('data:image/png;base64,'):
            raw=raw.split(',',1)[1]
        try:
            decoded=base64.b64decode(raw,validate=True)
        except (ValueError,base64.binascii.Error):
            return None
        if decoded.startswith(b'\xff\xd8\xff') or decoded.startswith(b'\x89PNG\r\n\x1a\n'):
            return decoded
    return None

def utc_now():
    return datetime.now(timezone.utc).isoformat(timespec='seconds')

def first(d,*names):
    if not isinstance(d,dict): return None
    for name in names:
        if name in d and d[name] is not None and (not isinstance(d[name], str) or d[name].strip()): return d[name]
    return None

def measured_temperature(item):
    """Only accept a finite, nonzero numeric API temperature (plugin policy).

    Do not infer temperature from other component properties or substitute 0
    for missing/invalid data. Keep the original numeric representation where
    possible so Jeedom receives the measurement and its real provenance.
    """
    value = first(item, 'Temperature', 'temperature')
    if isinstance(value, bool) or value is None:
        return None
    if isinstance(value, (int, float)):
        return value if math.isfinite(value) and value != 0 else None
    if isinstance(value, str):
        candidate = value.strip().replace(',', '.')
        if not candidate or not re.fullmatch(r'[+-]?(?:\d+(?:\.\d*)?|\.\d+)', candidate):
            return None
        try:
            return candidate if math.isfinite(float(candidate)) and float(candidate) != 0 else None
        except (ValueError, OverflowError):
            return None
    return None

def measured_humidity(item):
    """Accept only a real numeric percentage, never assume absent means 0%."""
    value=first(item,'Humidity','humidity')
    if value is None or isinstance(value,bool): return None
    try:
        if isinstance(value,str):
            value=value.strip().replace(',','.')
            if not re.fullmatch(r'[+-]?(?:\d+(?:\.\d*)?|\.\d+)',value): return None
        number=float(value)
    except (TypeError,ValueError,OverflowError): return None
    return number if math.isfinite(number) and 0<=number<=100 else None

def connection_indicator(item):
    """Only interpret explicit connectivity flags. Sensor availability is not
    inherited from the panel; generic Status and timestamps are not proof.
    Returns (bool, source API field) or (None, None).
    """
    if not isinstance(item,dict): return (None,None)
    positives=('Online','IsOnline','online','IsConnected','Connected')
    negatives=('IsOffline','Offline')
    for key in positives+negatives:
        if key not in item: continue
        val=item[key]
        if isinstance(val,bool): return ((not val) if key in negatives else val,key)
        if isinstance(val,int) and val in (0,1):
            return ((not bool(val)) if key in negatives else bool(val),key)
        if isinstance(val,str) and val.strip().lower() in ('true','false','0','1'):
            b=val.strip().lower() in ('true','1')
            return ((not b) if key in negatives else b,key)
    for key in ('ConnectionStatus','ConnectivityStatus','CommunicationStatus','ConnectionState','CommunicationState','DeviceStatus','SensorStatus'):
        val=item.get(key)
        if not isinstance(val,str): continue
        state=val.strip().lower().replace('_',' ').replace('-',' ')
        if state in ('online','connected','en ligne'): return (True,key)
        if state in ('offline','disconnected','hors ligne'): return (False,key)
    return (None,None)


def api_boolean(value):
    """Parse only explicit API booleans; unknown values are not connectivity evidence."""
    if isinstance(value, bool):
        return value
    if type(value) is int and value in (0, 1):
        return bool(value)
    if isinstance(value, str) and value.strip().lower() in ('true', 'false', '0', '1'):
        return value.strip().lower() in ('true', '1')
    return None


def identify_device_kind(item, endpoint_kind):
    """Prefer the device's hardware identity to the API endpoint category.

    Sector Alarm may report a contact through a generic endpoint or expose a
    camera-specific endpoint for another component. Never infer a new hardware
    category solely from a response wrapper when a known device type exists.
    """
    for field in ('Type', 'type', 'DeviceType', 'deviceType', 'ProductType',
                  'Model', 'model', 'Name', 'name'):
        value = item.get(field) if isinstance(item, dict) else None
        if not isinstance(value, str):
            continue
        normalized = value.strip().lower().replace('_', ' ').replace('-', ' ')
        if 'keypad' in normalized or 'key pad' in normalized: return ('keypad', 'hardware')
        if 'smoke' in normalized or 'optical' in normalized and 'detector' in normalized: return ('smoke', 'hardware')
        if ('contact' in normalized or 'door' in normalized or 'window' in normalized
                or 'shock detector' in normalized): return ('contact', 'hardware')
        if 'camera' in normalized or 'photo' in normalized: return ('camera', 'hardware')
        if 'pir' in normalized or 'motion' in normalized: return ('motion', 'hardware')
        if 'temperature' in normalized: return ('temperature', 'hardware')
        if 'humidity' in normalized: return ('humidity', 'hardware')
        if 'smartplug' in normalized or 'smart plug' in normalized: return ('smartplug', 'hardware')
        if 'lock' in normalized: return ('lock', 'hardware')
    return (endpoint_kind, 'endpoint' if endpoint_kind != 'unknown' else 'unknown')

# Debug data is shown only to plugin administrators on an explicit, manual
# discovery. Strip any authentication secrets, codes and large image payloads.
_SENSITIVE_KEYS = ('password', 'passwd', 'token', 'authorization', 'cookie',
                   'secret', 'panelcode', 'pincode', 'pin', 'credential',
                   'accesskey', 'apikey', 'imagedata', 'imagebase64',
                   'firstname', 'lastname', 'phonenumber', 'appuserid',
                   'installationaddress', 'emailaddress', 'mobilenumber')
def redact_discovery_raw(data, depth=0):
    if depth >= 14:
        return '[profondeur limitée]'
    if isinstance(data, dict):
        result = {}
        for index, (key, value) in enumerate(data.items()):
            if index >= 250:
                result['[champs supplémentaires]'] = '[limite atteinte]'
                break
            key = str(key)
            safe_key = re.sub(r'[^a-z0-9]', '', key.lower())
            if any(s in safe_key for s in _SENSITIVE_KEYS):
                result[key] = '[masqué]'
            else:
                result[key] = redact_discovery_raw(value, depth+1)
        return result
    if isinstance(data, list):
        result = [redact_discovery_raw(v, depth+1) for v in data[:250]]
        if len(data) > 250: result.append('[liste limitée]')
        return result
    if isinstance(data, str):
        return data if len(data) <= 2048 else data[:2048] + '… [valeur limitée]'
    return data if data is None or isinstance(data, (int, float, bool)) else str(data)[:256]

def snapshot_api_response(response):
    # Bound each endpoint so diagnostics cannot block the one-shot PHP bridge.
    formatted = json.dumps(redact_discovery_raw(response), ensure_ascii=False, indent=2)
    if len(formatted) > 110000:
        return {'truncated': True, 'excerpt': formatted[:110000],
                'message': 'Réponse partiellement affichée (taille limitée)'}
    return redact_discovery_raw(response)

# Device aggregation used by discovery and one-shot peripheral refresh.
# Inspired by the per-source coordinator of gjohansson-ST/sector, without its
# continuous polling: each request explicitly specifies which endpoints to read.

HARDWARE_TYPES = ('camera', 'contact', 'smoke', 'keypad', 'motion', 'lock', 'smartplug', 'leakage', 'siren')
SOURCE_PRIORITY = ('panel', 'temperatures', 'doors_windows', 'humidity', 'smoke',
                   'cameras', 'temperatures_v2', 'locks', 'smartplugs', 'leakage')


def recognized_kind(item, fallback='unknown'):
    """Never turn a keypad/camera into a 'temperature' peripheral."""
    types = ('Type', 'type', 'DeviceType', 'deviceType', 'ProductType',
             'ProductName', 'Model', 'model')
    names = types + ('Name', 'name', 'DeviceName', 'deviceName')
    for key in names:
        value = item.get(key) if isinstance(item, dict) else None
        if not isinstance(value, str) or not value.strip():
            continue
        text = re.sub(r'[^a-z0-9]+', ' ', value.lower()).strip()
        joined = text.replace(' ', '')
        kind = None
        if 'keypad' in joined or 'key pad' in text: kind = 'keypad'
        elif 'smartsiren' in joined or 'siren' in joined: kind = 'siren'
        elif 'smoke' in joined or 'optical' in joined and 'detector' in joined: kind = 'smoke'
        elif 'contact' in joined or 'door' in joined or 'window' in joined or 'shock' in joined: kind = 'contact'
        elif 'camera' in joined or 'camerapir' in joined or 'photo' in joined: kind = 'camera'
        elif 'motion' in joined or 'pir' in joined: kind = 'motion'
        elif 'smartplug' in joined or 'smart plug' in text: kind = 'smartplug'
        elif 'lock' in joined: kind = 'lock'
        elif 'leak' in joined or 'flood' in joined: kind = 'leakage'
        elif 'temperature' in joined: kind = 'temperature'
        elif 'humidity' in joined: kind = 'humidity'
        if kind is not None:
            # Explicit hardware Type beats a generic display Name; a category
            # inferred from a climate endpoint must never replace hardware.
            return kind, (3 if key in types else 2)
    if fallback in HARDWARE_TYPES:
        return fallback, 1
    return 'unknown', 0


def id_parts(item):
    """Return (stable ID, real serial, alias keys) without guessing from names."""
    serial_keys = ('SerialNo', 'SerialString', 'Serial', 'serialNumber', 'SerialNumber')
    id_keys = ('DeviceId', 'deviceId', 'Id', 'id')
    serials = [str(item[key]).strip() for key in serial_keys
               if item.get(key) is not None and str(item[key]).strip()]
    ids = [str(item[key]).strip() for key in id_keys
           if item.get(key) is not None and str(item[key]).strip()]
    real_serial = serials[0] if serials else ''
    identity = real_serial or (ids[0] if ids else '')
    aliases = {'S:' + value.casefold() for value in serials}
    aliases.update('I:' + value.casefold() for value in ids)
    return identity, real_serial, aliases


def walk_devices(response):
    """Read both HA structures and typed top-level lists; not arbitrary JSON.

    Scanning unrelated lists (logs, events, JSON metadata) would manufacture
    devices, so only recognized device containers and wrappers are visited.
    """
    devices = []
    seen_nodes = set()
    collection_keys = {'Devices', 'devices', 'Components', 'components',
                       'Sensors', 'sensors', 'Peripherals', 'peripherals',
                       'Temperatures', 'temperatures', 'Locks', 'locks',
                       'Smartplugs', 'SmartPlugs', 'smartplugs', 'Cameras',
                       'cameras', 'Items', 'items', 'LeakageDetectors', 'leakageDetectors', 'LeakDetectors', 'leakDetectors'}
    wrapper_keys = {'Sections', 'sections', 'Places', 'places', 'Floors',
                    'floors', 'Rooms', 'rooms', 'Data', 'data', 'Result',
                    'result', 'Panel', 'panel', 'HouseCheck', 'houseCheck'}

    def scan(node, depth, as_device=False):
        if depth > 12 or not isinstance(node, (dict, list)):
            return
        if id(node) in seen_nodes:
            return
        seen_nodes.add(id(node))
        if isinstance(node, list):
            for item in node[:1000]:
                scan(item, depth+1, as_device)
        else:
            if as_device and id_parts(node)[0]:
                devices.append(node)
            for key, value in node.items():
                if key in collection_keys and isinstance(value, (dict, list)):
                    scan(value, depth+1, True)
                elif key in wrapper_keys and isinstance(value, (dict, list)):
                    scan(value, depth+1, False)

    scan(response, 0, isinstance(response, list))
    return devices


def extract_humidity_averages(response):
    """Read true section/place averages, never promote them to device humidity.

    Identity is stable across renames: floor Key and place Id (falling back
    to the structural key/index when absent). The containing Jeedom panel is
    the namespace; two installations never share command IDs/values.
    """
    if not isinstance(response, dict):
        return []
    sections = response.get('Sections') or response.get('sections')
    if not isinstance(sections, list):
        return []
    averages = []
    seen = set()

    def add(level, parts, description, raw_value):
        if len(averages) >= 120:
            return
        value = measured_humidity({'Humidity': raw_value})
        if value is None:
            return
        # Only use stable, structural identifiers. Place names are labels,
        # not physical sensor IDs, and are not propagated to devices.
        identity = json.dumps([level] + parts, ensure_ascii=False, separators=(',', ':'))
        logical = 'avg_humidity_' + level + '_' + hashlib.sha256(identity.encode('utf-8')).hexdigest()[:20]
        if logical in seen:
            return
        seen.add(logical)
        averages.append({'logical_id': logical, 'level': level,
                         'name': 'Humidité moyenne — ' + description[:110],
                         'humidity': value})

    for section_idx, section in enumerate(sections[:40]):
        if not isinstance(section, dict):
            continue
        floor_name = str(first(section, 'Name', 'FriendlyName') or 'Étage {}'.format(section_idx + 1)).strip()[:60]
        floor_key = str(first(section, 'Key') or 'index:{}'.format(section_idx)).strip()[:80]
        add('floor', [floor_key], floor_name, section.get('AverageHumidity'))
        places = section.get('Places') or section.get('places')
        if not isinstance(places, list):
            continue
        for place_idx, place in enumerate(places[:100]):
            if not isinstance(place, dict):
                continue
            place_name = str(first(place, 'FriendlyName', 'Name') or 'Pièce {}'.format(place_idx + 1)).strip()[:60]
            place_key = str(first(place, 'Id', 'Key') or 'index:{}'.format(place_idx)).strip()[:100]
            add('room', [floor_key, place_key], floor_name + ' / ' + place_name,
                place.get('AverageHumidity'))
    return averages


def assemble_installation(pid, token, include_raw, action, args):
    """Per-installation, per-serial aggregation with endpoint capability cache."""
    entry = {'id': pid, 'name': 'Centrale', 'devices': [], 'warnings': [],
             'sources': {}, 'endpoint_support': {}, 'endpoint_preferences': {},
             'source_health': {}, 'capabilities': [], 'is_legacy': None,
             'humidity_averages': []}
    if include_raw: entry['raw_api'] = {}
    found = {}
    alias_index = {}
    skipped = set(args.get('unsupported_sources', [])) if action != 'discover' or not include_raw else set()
    preferences = args.get('endpoint_preferences', {})
    if not isinstance(preferences, dict): preferences = {}
    desired_kind = str(args.get('device_type') or '').lower() if action == 'device_refresh' else ''
    candidate_kinds = {'contact': {'doors_windows'}, 'smoke': {'smoke'},
                       'camera': {'cameras'}, 'motion': {'cameras'},
                       'smartplug': {'smartplugs'}, 'lock': {'locks'},
                        'leakage': {'leakage'}}
    panel_info = {}

    def add(item, endpoint_kind, source):
        if not isinstance(item, dict):
            return
        identity, serial, aliases = id_parts(item)
        if not identity:
            return
        selected = None
        # Prefer the real SerialNo/SerialString/Serial over an opaque API ID.
        for alias in sorted(aliases, key=lambda x: 0 if x.startswith('S:') else 1):
            key = alias_index.get(alias)
            if key is None:
                continue
            previous = found[key]
            if serial and previous.get('serial_no') and previous['serial_no'].casefold() != serial.casefold():
                continue
            selected = previous
            break
        # Some generations expose only an Id in GetPanel and the same value
        # as SerialString in housecheck. Reconcile the equal textual identity,
        # but never join two objects carrying different real serial numbers.
        if selected is None and serial:
            prior_key = alias_index.get('I:' + serial.casefold())
            if prior_key is not None and not found[prior_key].get('serial_no'):
                selected = found[prior_key]
        if selected is None and not serial:
            prior_key = alias_index.get('S:' + identity.casefold())
            if prior_key is not None:
                selected = found[prior_key]
        kind, confidence = recognized_kind(item, endpoint_kind)
        label = first(item, 'Label', 'label', 'DisplayName', 'displayName', 'FriendlyName', 'friendlyName')
        label = str(label).strip() if label is not None else ''
        generic = first(item, 'Name', 'name', 'DeviceName', 'deviceName')
        generic = str(generic).strip() if generic is not None else ''
        if selected is None:
            key = identity.casefold()
            if key in found and found[key].get('serial_no', '').casefold() != serial.casefold():
                key = 'id:' + identity.casefold()  # Distinct serial and ID scopes
            selected = {'id': identity, 'serial_no': serial, 'name': label or generic or 'Périphérique',
                        'label': label, 'api_name': generic, 'name_source': ('label' if label else 'name' if generic else 'fallback'), 'name_rank': (-1), 'kind': kind,
                        'kind_origin': ('hardware' if confidence >= 2 else 'endpoint' if confidence else 'unknown'),
                        'kind_rank': confidence, 'api_type': first(item, 'Type', 'type', 'DeviceType', 'deviceType'),
                        'data': {'temperature_sources': {}, 'humidity_sources': {},
                                 'battery_field_sources': {}, 'connection_sources': {},
                                 'source_observations': {}}}
            found[key] = selected
        # Alias mappings refer only to the selected serial-safe object.
        for alias in aliases:
            previous_key = alias_index.get(alias)
            if previous_key is None or found[previous_key] is selected:
                alias_index[alias] = next(k for k, v in found.items() if v is selected)
        if serial and not selected['serial_no']:
            selected['serial_no'] = serial
        if serial and not selected['data'].get('serial_no'):
            selected['data']['serial_no'] = serial
        # GetPanel.Label is a hardware model (e.g. Camera Motion Detector).
        # Housecheck/temperature Label is the user-visible location, e.g.
        # "1er étage salon". Rank sources rather than using suffix matching:
        # an actual location must override the earlier hardware model.
        # Legacy temperatures also carry the location, but v2 has priority.
        name_ranks = {'panel': 0, 'doors_windows': 2, 'humidity': 2,
                      'smoke': 2, 'cameras': 2, 'temperatures': 3,
                      'temperatures_v2': 4}
        rank = name_ranks.get(source, 1)
        if label and rank >= selected.get('name_rank', -1):
            selected['label'] = label
            selected['name'] = label
            selected['name_source'] = 'label'
            selected['name_rank'] = rank
        elif generic and not selected['label'] and not selected['api_name']:
            selected['api_name'] = generic
            selected['name'] = generic
            selected['name_source'] = 'name'
        if confidence > selected['kind_rank'] and (kind in HARDWARE_TYPES or selected['kind'] not in HARDWARE_TYPES):
            selected['kind'] = kind
            selected['kind_rank'] = confidence
            selected['kind_origin'] = 'hardware' if confidence >= 2 else 'endpoint'
        if selected['api_type'] is None:
            selected['api_type'] = first(item, 'Type', 'type', 'DeviceType', 'deviceType')
        data = selected['data']
        # As in HA, a physical device has several endpoint-specific entities.
        # Keep only explicitly recognized measurements: no full untrusted API
        # object is persisted in Jeedom configuration or logs.
        observations = data.setdefault('source_observations', {})
        observed = observations.setdefault(source, {'collected_at': utc_now(), 'fields': {}})
        values = observed['fields']
        for logical, aliases in (
            ('temperature', ('Temperature', 'temperature')),
            ('humidity', ('Humidity', 'humidity')),
            ('closed', ('Closed', 'closed')),
            ('open', ('Open', 'IsOpen', 'DoorOpen')),
            ('alarm', ('Alarm', 'alarm')),
            ('motion', ('Motion', 'MotionDetected', 'motionDetected')),
            ('tamper', ('Tamper', 'TamperDetected', 'tamperDetected')),
            ('last_seen', ('LastSeen', 'LastCommunication', 'lastSeen', 'lastCommunication')),
            ('LowBattery', ('LowBattery',)),
            ('BatteryLow', ('BatteryLow',)),
            ('BatteryLevel', ('BatteryLevel',)),
            # Camera housecheck supervision is not a generic detector field.
            ('SupervisionAlarm', ('SupervisionAlarm',)),
            ('Active', ('Active',)),
            ('Bypass', ('Bypass',)),
        ):
            value = first(item, *aliases)
            if isinstance(value, (str, bool, int, float)):
                if logical == 'temperature':
                    value = measured_temperature(item)
                elif logical == 'humidity':
                    value = measured_humidity(item)
                if value is not None:
                    values.setdefault(logical, value)
        temperature = measured_temperature(item)
        if temperature is not None:
            data['temperature_sources'].setdefault(source, temperature)
        humidity = measured_humidity(item)
        if humidity is not None:
            data['humidity_sources'].setdefault(source, humidity)
        for field in ('LowBattery', 'BatteryLow', 'BatteryLevel'):
            value = item.get(field)
            if value is not None and isinstance(value, (bool, int, float, str)):
                data.setdefault('raw_' + field, value)
                data['battery_field_sources'].setdefault(field, {})[source] = value
        # Camera housecheck explicitly reports a supervision alarm. On this
        # installation, true correlates with the offline camera and false
        # with the four functioning cameras. Interpret it as connectivity
        # for *cameras only*, retaining the raw evidence separately for a
        # subsequent online/offline transition test. 'Active' only denotes an
        # enabled camera; it must never override a supervision fault.
        # No new API request is needed: all flags come from 'cameras'.
        supervision = None
        if source == 'cameras' and selected['kind'] == 'camera':
            supervision = api_boolean(item.get('SupervisionAlarm'))
            if supervision is not None:
                data['supervision_alarm'] = supervision
            active = api_boolean(item.get('Active'))
            if active is not None:
                data['device_active'] = active
            bypass = api_boolean(item.get('Bypass'))
            if bypass is not None:
                data['device_bypass'] = bypass
        # Keep all explicit sensor-level connectivity reports, without ever
        # inheriting the panel's IsOnline or guessing from missing temperature.
        online, online_key = connection_indicator(item)
        if supervision is not None:
            online, online_key = (not supervision), 'SupervisionAlarm'
        if online is not None:
            data['connection_sources'][source] = {'online': online, 'field': online_key}
            observed['fields']['online'] = online
            observed['fields']['online_field'] = online_key
        for field, keys in {
            'motion': ('Motion', 'MotionDetected', 'motionDetected'),
            'tamper': ('Tamper', 'TamperDetected', 'tamperDetected'),
            'last_seen': ('LastSeen', 'LastCommunication', 'lastSeen', 'lastCommunication'),
        }.items():
            value = first(item, *keys)
            if value is not None and isinstance(value, (bool, int, float, str)):
                data.setdefault(field, value)
        closed = first(item, 'Closed', 'closed')
        if isinstance(closed, bool) and 'open' not in data:
            data['open'] = not closed
        else:
            opened = first(item, 'Open', 'IsOpen', 'DoorOpen')
            if isinstance(opened, bool) and 'open' not in data:
                data['open'] = opened
        alarm = first(item, 'Alarm', 'alarm')
        if isinstance(alarm, bool) and source == 'smoke':
            data.setdefault('smoke', alarm)
        if isinstance(alarm, bool) and selected['kind'] == 'smoke':
            data.setdefault('smoke', alarm)
        # Binary warnings: a missing warning is unknown, NOT 'false'.
        # Retain raw API values independently for diagnostics.
        for battery_key in ('LowBattery', 'BatteryLow'):
            if battery_key in item:
                battery = api_boolean(item[battery_key])
                if battery is not None:
                    data['battery_low'] = battery if 'battery_low' not in data else (data['battery_low'] or battery)
        if selected['kind'] == 'leakage' or source == 'leakage':
            for leak_key in ('Leakage', 'WaterLeak', 'LeakDetected', 'WaterDetected', 'Alarm'):
                if leak_key in item:
                    leak = api_boolean(item[leak_key])
                    if leak is not None:
                        data.setdefault('water_leak', leak)
                        break

    def finalize():
        # Pick one measurement for Jeedom without losing the original sources.
        for device in found.values():
            data = device['data']
            connection_sources = data.get('connection_sources') or {}
            if connection_sources:
                states = {value['online'] for value in connection_sources.values()}
                if len(states) == 1:
                    online = states.pop()
                    data['online'] = online
                    data['connection_status'] = 'En ligne' if online else 'Hors ligne'
                else:
                    # Conflicting sources do not prove either state.
                    data.pop('online', None)
                    data['connection_status'] = 'Inconnu'
            else:
                # No sensor-level connectivity evidence is not 'online'. Do not
                # borrow the panel's connectivity or infer it from measurements.
                # The explicit unknown status also invalidates an old displayed
                # status when this endpoint stops reporting connectivity.
                data.pop('connection_sources', None)
                data['connection_status'] = 'Inconnu'
            if not data.get('battery_field_sources'):
                data.pop('battery_field_sources', None)
            for measurement, choices in (
                ('temperature', ('temperatures_v2', 'temperatures', 'cameras', 'doors_windows', 'smoke', 'humidity', 'leakage', 'locks', 'smartplugs', 'panel')),
                ('humidity', ('humidity',) + SOURCE_PRIORITY),
            ):
                origins = data.get(measurement + '_sources', {})
                for source in dict.fromkeys(choices):
                    value = origins.get(source)
                    if value is None:
                        continue
                    if measurement == 'temperature' and measured_temperature({'Temperature': value}) is None:
                        continue  # Zero is ignored for all temperature sources.
                    data[measurement] = value
                    data[measurement + '_source'] = source
                    break
                if not origins:
                    data.pop(measurement + '_sources', None)
        entry['devices'] = list(found.values())
        return entry

    def fetch(source, paths, payload, kind):
        nonlocal panel_info
        if source in skipped:
            entry['sources'][source] = 'ignoré (API incompatible)'
            # Cached incompatibility is not a new failing API call.
            return
        requested_order = list(range(len(paths)))
        preferred = preferences.get(source)
        if isinstance(preferred, int) and 0 <= preferred < len(paths):
            requested_order = [preferred] + [x for x in requested_order if x != preferred]
        error = None
        all_unsupported = True
        entry['source_health'][source] = {'status': 'error', 'last_attempt': utc_now(), 'records': 0}
        for variant in requested_order:
            path = paths[variant]
            try:
                response = request(path, token, payload)
                if include_raw:
                    entry['raw_api'][source] = {'endpoint': path, 'response': snapshot_api_response(response)}
                if source == 'humidity':
                    entry['humidity_averages'] = extract_humidity_averages(response)
                if source == 'panel' and isinstance(response, dict):
                    # Panel capabilities are the routing hints used by HA.
                    # Do not confuse a missing Capabilities field with a
                    # confirmed non-legacy installation.
                    wrappers = [response]
                    for name in ('Panel', 'panel', 'Data', 'data', 'Result', 'result'):
                        if isinstance(response.get(name), dict):
                            wrappers.append(response[name])
                    panel_info = next((w for w in wrappers if isinstance(w.get('Capabilities'), list)), response)
                    caps = panel_info.get('Capabilities')
                    if isinstance(caps, list):
                        entry['capabilities'] = [str(c) for c in caps if isinstance(c, str)][:60]
                        entry['is_legacy'] = 'UseLegacyHomeScreen' in entry['capabilities']
                records = walk_devices(response)
                for item in records:
                    add(item, kind, source)
                # The count describes actual records returned by THIS endpoint,
                # not only newly created devices. Merged climate data therefore
                # no longer misleadingly appears as '0 peripherals'.
                entry['sources'][source] = sum(bool(id_parts(item)[0]) for item in records)
                entry['endpoint_support'][source] = True
                entry['endpoint_preferences'][source] = variant
                entry['source_health'][source] = {
                    'status': 'ok', 'last_attempt': entry['source_health'][source]['last_attempt'],
                    'last_success': utc_now(), 'records': entry['sources'][source],
                    'variant': variant
                }
                return
            except SectorError as exc:
                error = str(exc)
                if not re.search(r'\(HTTP (?:400|404)\)$', error):
                    all_unsupported = False
                    break
        if all_unsupported:
            entry['endpoint_support'][source] = False
        else:
            entry['endpoint_support'][source] = None
        entry['sources'][source] = 'indisponible'
        entry['warnings'].append(source + ' indisponible (' + (error or 'erreur inconnue') + ')')
        entry['source_health'][source]['error'] = error or 'inconnu'
        entry['source_health'][source]['status'] = 'unsupported' if all_unsupported else 'error'
        if include_raw:
            entry['raw_api'][source] = {'error': error or 'inconnu'}

    enc = urllib.parse.urlencode({'panelId': pid})
    quoted_pid = urllib.parse.quote(pid, safe='')
    specs = {
        'panel': (['/api/Panel/GetPanel?' + enc], None, 'unknown'),
        'temperatures': (['/api/Panel/GetTemperatures?' + enc], None, 'temperature'),
        'doors_windows': (['/api/housecheck/doorsandwindows',
                           '/api/v2/housecheck/doorsandwindows'], {'PanelId': pid}, 'contact'),
        'humidity': (['/api/housecheck/panels/' + quoted_pid + '/humidity',
                      '/api/v2/housecheck/panels/' + quoted_pid + '/humidity'], None, 'humidity'),
        'smoke': (['/api/v2/housecheck/smokedetectors'], {'PanelId': pid}, 'smoke'),
        'cameras': (['/api/v2/housecheck/cameras/' + quoted_pid], None, 'camera'),
        'temperatures_v2': (['/api/v2/housecheck/temperatures'], {'PanelId': pid}, 'temperature'),
        'locks': (['/api/panel/GetLockStatus?' + enc], None, 'lock'),
        'smartplugs': (['/api/panel/GetSmartplugStatus?' + enc], None, 'smartplug'),
        'leakage': (['/api/v2/housecheck/leakagedetectors'], {'PanelId': pid}, 'leakage'),
    }
    # Always fetch GetPanel first: canonical inventory, hardware type, aliases.
    fetch('panel', *specs['panel'])
    kinds_found = {device['kind'] for device in found.values()}
    # Follow HA's endpoint/capability selection on routine refreshes, while
    # an explicit manual discovery can probe optional endpoints again to
    # diagnose missing measures and update capability preferences.
    legacy = entry['is_legacy'] is True
    panel_has_legacy_temperatures = bool(first(panel_info, 'Temperatures', 'temperatures'))
    known_supported = set(preferences)
    if action == 'device_refresh':
        if legacy:
            skipped.update(source for source in ('doors_windows','humidity','smoke','cameras','temperatures_v2','leakage')
                           if source not in known_supported)
        elif entry['is_legacy'] is False and not panel_has_legacy_temperatures:
            skipped.add('temperatures')
        # Camera inventory endpoint is not supported by upstream HA;
        # avoid calling it during device refresh unless discovery proved it.
        if 'cameras' not in known_supported:
            skipped.add('cameras')
    # Preserve the previous 6 proven sources while minimizing per-device refresh.
    sources = ['temperatures', 'doors_windows', 'humidity', 'smoke', 'cameras']
    if action == 'device_refresh':
        associated = set()
        for family, extra in candidate_kinds.items():
            if family in desired_kind:
                associated |= extra
        if desired_kind and desired_kind not in ('unknown', 'temperature', 'humidity'):
            sources = ['temperatures', 'humidity'] + sorted(associated)
        # Reuse known V2 support for ALL peripheral types, including
        # generic temperature/humidity and unknown hardware.
        if 'temperatures_v2' in preferences:
            sources.insert(0, 'temperatures_v2')
        # Legacy temperature availability is not proof other sensors are absent.
    else:
        # Optional endpoints are attempted on manual discovery and remembered
        # afterwards, just as HA scans API support once per panel.
        sources += ['temperatures_v2']
        if 'lock' in kinds_found:
            sources.append('locks')
        if 'smartplug' in kinds_found:
            sources.append('smartplugs')
        # Manual discovery probes optional leak sensors even when GetPanel does
        # not enumerate them; the result is cached to avoid routine 404 calls.
        sources.append('leakage')
    for source in dict.fromkeys(sources):
        fetch(source, *specs[source])
    return finalize()

def main(args):
    started=time.monotonic()
    email=args.get('email',''); password=args.get('password',''); action=args.get('action','status')
    if not email or not password: raise SectorError('Identifiants manquants')
    login=request('/api/Login/Login',payload={'UserId':email,'Password':password},context='login')
    token=first(login,'AuthorizationToken')
    if not token: raise SectorError('Jeton de connexion absent')
    # Authentication-only probe: do not fetch panels, sensors or alarm status.
    if action == 'auth_test':
        return {'ok': True, 'authenticated': True}
    panels=request('/api/account/GetPanelList',token)
    if not isinstance(panels,list) or not panels: raise SectorError('Aucune centrale accessible')
    panel_id=str(args.get('panel_id') or panels[0].get('PanelId',''))
    if panel_id not in [str(p.get('PanelId')) for p in panels]: raise SectorError('Centrale inconnue')
    if action=='panels': return {'ok':True,'panels':[{'id':str(p.get('PanelId')),'name':str(p.get('DisplayName','Centrale'))} for p in panels]}
    if action == 'camera_image':
        serial = str(args.get('serial_no') or '').strip()
        if not re.fullmatch(r'[A-Za-z0-9_-]{1,80}', serial):
            raise SectorError('Numéro de série caméra invalide')
        # One GET: capture trigger (not deprecated POST GetCameraImage).
        # Minimal fresh alarm status, sharing the existing authenticated session.
        status=request('/api/panel/GetPanelStatus?'+urllib.parse.urlencode({'panelId':panel_id}),token)
        value=first(status,'AlarmStatus','alarmStatus','Status','status')
        if isinstance(value,dict): value=first(value,'AlarmStatus','alarmStatus','Status')
        if type(value) is not int or value!=3:
            return {'ok':True,'capture_skipped':True,'state':{1:'désarmée',2:'partielle',3:'armée'}.get(value,'inconnu') if type(value) is int else 'inconnu'}
        remaining=int(args.get('camera_budget',90))-(time.monotonic()-started)-5
        if remaining <= 0:
            raise SectorError('Budget de capture épuisé', {'failure': 'timeout'})
        return camera_capture_request(panel_id, serial, token, timeout=min(80,remaining))

    if action in ('discover', 'device_refresh'):
        include_raw = action == 'discover' and args.get('include_raw') is True
        requested = str(args.get('panel_id') or '')
        if requested:
            panels = [p for p in panels if str(p.get('PanelId')) == requested]
        elif len(panels) != 1:
            raise SectorError('Plusieurs alarmes accessibles : sélectionnez une installation distante')
        installations = []
        for panel in panels:
            pid = str(panel.get('PanelId', ''))
            entry = assemble_installation(pid, token, include_raw, action, args)
            entry['name'] = str(panel.get('DisplayName') or panel.get('Name') or 'Centrale')
            if not entry['devices']:
                entry['warnings'].append('Aucun périphérique identifiable dans les réponses API')
            installations.append(entry)
        if action == 'device_refresh':
            target = str(args.get('device_id') or '').strip().casefold()
            target_serial = str(args.get('serial_no') or '').strip().casefold()
            for installation in installations:
                for device in installation['devices']:
                    # The remote primary ID can change between API generations.
                    # Match an existing Jeedom peripheral by ID or verified serial.
                    by_id = str(device['id']).casefold() == target
                    by_serial = target_serial and str(device.get('serial_no') or '').casefold() == target_serial
                    if by_id or by_serial:
                        if target_serial and device.get('serial_no') and str(device['serial_no']).casefold() != target_serial:
                            continue
                        if by_serial and not by_id:
                            device['id'] = str(args.get('device_id'))
                        return {'ok': True, 'device': device, 'panel_id': installation['id'],
                                'endpoint_support': installation['endpoint_support'],
                                'endpoint_preferences': installation['endpoint_preferences'],
                                'source_health': installation['source_health'],
                                'capabilities': installation['capabilities'],
                                'is_legacy': installation['is_legacy']}
            raise SectorError('Périphérique non trouvé dans la réponse API')
        return {'ok': True, 'installations': installations}
    path='/api/panel/GetPanelStatus?'+urllib.parse.urlencode({'panelId':panel_id})
    status=request(path,token)
    if action in ('arm','partial','disarm'):
        pin=str(args.get('pin') or '')
        if not re.fullmatch(r'\d{4,10}',pin): raise SectorError('PIN invalide (4 à 10 chiffres)')
        # Do not issue commands when offline if API explicitly exposes this information.
        online=first(status,'Online','IsOnline','online')
        if online is False: raise SectorError('Centrale hors ligne')
        endpoint={'arm':'Arm','partial':'PartialArm','disarm':'Disarm'}[action]
        request('/api/Panel/'+endpoint,token,{'PanelId':panel_id,'PanelCode':pin},context='alarm_action')
        status=request(path,token)
    # Raw API schemas differ by region. Keep unknown states unknown rather than guessing.
    value=first(status,'AlarmStatus','alarmStatus','Status','status')
    if isinstance(value,dict): value=first(value,'AlarmStatus','alarmStatus','Status')
    state={1:'désarmée',2:'partielle',3:'armée'}.get(value,'inconnu') if type(value) is int else 'inconnu'
    online=first(status,'Online','IsOnline','online')
    return {'ok':True,'panel_id':panel_id,'state':state,'state_code':value if isinstance(value,(int,str)) else None,'online':online if isinstance(online,bool) else None,'command_sent':action!='status','verification':'état non confirmé' if action!='status' and state=='inconnu' else 'lecture effectuée'}

if __name__=='__main__':
    try:
        data=json.loads(sys.stdin.read(32768))
        print(json.dumps(main(data),ensure_ascii=False))
    except SectorError as error:
        response = {'ok': False, 'error': str(error)[:180]}
        if error.diagnostic:
            response['diagnostic'] = error.diagnostic
        print(json.dumps(response, ensure_ascii=False))
    except (ValueError, KeyError, TypeError):
        print(json.dumps({
            'ok': False,
            'error': 'Données invalides ou inattendues dans le client Sector',
        }, ensure_ascii=False))
    except Exception:
        print(json.dumps({'ok':False,'error':'Erreur inattendue du client Sector'},ensure_ascii=False))

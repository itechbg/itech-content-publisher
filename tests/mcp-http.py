"""Integration-only HTTP test against a disposable local WP server."""
import base64
import json
import os
import urllib.error
import urllib.request

url = 'http://127.0.0.1:8085/index.php?rest_route=/mcp/mcp-adapter-default-server'
password = os.environ['ICP_TEST_PASSWORD']
auth = 'Basic ' + base64.b64encode(('icp-agent:' + password).encode()).decode()
session = None
protocol = '2025-11-25'

def call(method, params=None, request_id=1, authenticated=True):
    global session
    message = {'jsonrpc': '2.0', 'method': method}
    if params is not None:
        message['params'] = params
    if request_id is not None:
        message['id'] = request_id
    headers = {'Content-Type': 'application/json', 'Accept': 'application/json, text/event-stream'}
    if authenticated:
        headers['Authorization'] = auth
    if session and authenticated:
        headers['Mcp-Session-Id'] = session
    if method != 'initialize':
        headers['MCP-Protocol-Version'] = protocol
    req = urllib.request.Request(url, data=json.dumps(message).encode(), headers=headers)
    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            if authenticated:
                session = resp.headers.get('Mcp-Session-Id', session)
            raw = resp.read().decode()
            if 'text/event-stream' in resp.headers.get('Content-Type', ''):
                raw = next((line[5:].strip() for line in raw.splitlines() if line.startswith('data:')), '')
            return resp.status, json.loads(raw) if raw.strip() else {}
    except urllib.error.HTTPError as e:
        return e.code, {}

params = {'protocolVersion': protocol, 'capabilities': {}, 'clientInfo': {'name': 'itech-ci', 'version': '1'}}
status, _ = call('initialize', params, authenticated=False)
assert status in (401, 403), ('anonymous unexpectedly accepted', status)
status, response = call('initialize', params)
assert status == 200 and 'result' in response, ('MCP initialize', status, response)
protocol = response['result']['protocolVersion']
status, _ = call('notifications/initialized', request_id=None)
assert status in (200, 202, 204), ('notification', status)
status, response = call('tools/list', {}, 2)
assert status == 200 and 'result' in response, ('tools/list', status, response)
tools = response['result']['tools']
executor = next((t['name'] for t in tools if t['name'].endswith('execute-ability')), None)
assert executor, tools
status, response = call('tools/call', {'name': executor, 'arguments': {'ability_name': 'itech-content/save-draft', 'parameters': {'title': 'MCP smoke article', 'content': '<p>Draft via authenticated HTTP</p>', 'slug': 'itech-mcp-smoke'}}}, 3)
assert status == 200 and 'result' in response and not response['result'].get('isError'), ('MCP draft', status, response)
serialized = json.dumps(response['result'])
assert 'draft' in serialized.lower() and 'success' in serialized.lower() and '"error"' not in serialized.lower(), response
print('PASS: anonymous refusal, application password, MCP initialize/list/execute')

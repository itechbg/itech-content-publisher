"""Real MCP HTTP smoke against dedicated OAuth server; no real user credentials."""
import json, os, urllib.request, urllib.error
base = "http://localhost:8085"
token = os.environ["ICP_OAUTH_TOKEN"]
url = base + "/index.php?rest_route=/mcp/itech-content-server"
session = None
protocol = "2025-11-25"
def call(method, params=None, auth=True, id=1, endpoint=url):
    global session
    msg = {"jsonrpc":"2.0","method":method}
    if params is not None: msg["params"]=params
    if id is not None: msg["id"]=id
    headers={"Content-Type":"application/json","Accept":"application/json, text/event-stream","MCP-Protocol-Version":protocol}
    if auth: headers["Authorization"]="Bearer "+token
    if session and auth: headers["Mcp-Session-Id"]=session
    request=urllib.request.Request(endpoint, data=json.dumps(msg).encode(),headers=headers)
    try:
        with urllib.request.urlopen(request,timeout=20) as r:
            if auth: session=r.headers.get("Mcp-Session-Id",session)
            raw=r.read().decode()
            if "text/event-stream" in r.headers.get("Content-Type",""):
                raw=next((x[5:].strip() for x in raw.splitlines() if x.startswith("data:")),"")
            return r.status,json.loads(raw) if raw.strip() else {},r.headers
    except urllib.error.HTTPError as e: return e.code,{},e.headers
params={"protocolVersion":protocol,"capabilities":{},"clientInfo":{"name":"oauth-ci","version":"1"}}
status,_,headers=call("initialize",params,False)
assert status==401 and "resource_metadata" in headers.get("WWW-Authenticate",""), (status,dict(headers))
for path in ["/.well-known/oauth-authorization-server/itech-oauth","/.well-known/oauth-protected-resource/wp-json/mcp/itech-content-server"]:
    with urllib.request.urlopen(base+path,timeout=20) as r:
        data=json.load(r)
        assert "issuer" in data or "resource" in data,data
status,data,_=call("initialize",params)
assert status==200 and "result" in data,(status,data)
protocol=data["result"]["protocolVersion"]
status,_,_=call("notifications/initialized",id=None)
assert status in (200,202,204),status
status,data,_=call("tools/list",{},id=2)
assert status==200 and "result" in data,(status,data)
tools=data["result"]["tools"]
assert tools and all(t["name"].startswith("itech-content") for t in tools),tools
tool=next(t["name"] for t in tools if t["name"].endswith("save-draft"))
status,data,_=call("tools/call",{"name":tool,"arguments":{"title":"OAuth MCP test","content":"<p>OAuth draft</p>","slug":"itech-oauth-smoke"}},id=3)
assert status==200 and "result" in data and not data["result"].get("isError"),(status,data)
status,_,_=call("initialize",params,endpoint=base+"/index.php?rest_route=/mcp/mcp-adapter-default-server")
assert status in (401,403),status
print("PASS: well-known discovery, OAuth MCP initialize, isolated tools, draft and default-server denial")

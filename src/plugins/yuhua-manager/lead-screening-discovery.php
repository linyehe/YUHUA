<?php
defined('ABSPATH') || exit;

// Request-local trace. Never persist URLs, credentials, request data or raw responses.
function yh_search_trace($event=null) {
    static $entries=[];
    if ($event===false) { $entries=[]; return; }
    if ($event===null) return $entries;
    $entries[]=$event;
}

function yh_search_diagnose($reply,$info,$errno,$elapsed,$limit) {
    $transport=is_wp_error($reply);
    $status=$transport ? (int)($info['http_code'] ?? 0) : (int)wp_remote_retrieve_response_code($reply);
    $times=[];
    foreach (['namelookup_time','connect_time','appconnect_time','pretransfer_time','starttransfer_time'] as $field) {
        $times[]=round(1000*($info[$field] ?? 0),2);
    }
    [$dns,$tcp,$tls,$ready,$first]=$times;
    $details=[];
    $previous=0;
    foreach (['DNS','TCP','TLS','请求就绪','首字节'] as $i=>$label) {
        if (!$times[$i]) continue;
        if ($i===4 && !$previous) $label='首字节累计';
        if ($i!==3) $details[]=$label.' +'.round(max(0,$times[$i]-$previous),1).'ms';
        $previous=$times[$i];
    }
    if ($transport) {
        $kind=$reply->get_error_code();
        $msg=$reply->get_error_message();
        if (!$errno && preg_match('/cURL error (\d+)/i',$msg,$match)) $errno=(int)$match[1];
        $stage=match ($errno) {
            5,6=>'域名解析失败',
            7=>'无法建立 TCP 连接',
            35,51,58,60,77,83,90=>'TLS 握手或证书校验失败',
            28=>match(true) {
                $first>0 || !empty($info['size_download'])=>'响应接收超时',
                $ready>0 || $tls>0=>'等待响应首字节超时',
                $tcp>0=>'连接后握手超时',
                $dns>0=>'建立连接超时',
                (bool)preg_match('/resolv/i',$msg)=>'域名解析超时',
                default=>'请求超时，阶段未知',
            },
            52=>'对端未返回数据',56=>'接收响应失败',
            default=>match ($kind) {
                'expired'=>'任务已暂停或失效','budget'=>'达到调用预算',
                'http_request_not_executed','http_request_rejected'=>'请求被本地策略拦截',
                default=>($info?'传输异常':'未取得连接详情'),
            },
        };
        if ($errno) $stage.=' · cURL '.$errno;
    } else {
        $body=json_decode(wp_remote_retrieve_body($reply),true);
        $stage='HTTP '.$status;
        if (!is_array($body)) $stage.=' · 非 JSON 响应';
        elseif (isset($body['error']) || $status>=400) {
            $error=$body['error'] ?? [];
            $stage.=' · '.match ($status) {
                400,422=>'请求参数或模型不兼容',401=>'鉴权失败',402=>'余额不足',403=>'访问受限',
                404,405=>'接口或模型不可用',429=>'限流或配额不足',502=>'网关异常',503=>'服务不可用',504=>'网关超时',
                default=>'服务端返回错误',
            };
            foreach (['status','type','code'] as $field) {
                $v=$error[$field] ?? null;
                if (is_int($v) || in_array($v,['INVALID_ARGUMENT','PERMISSION_DENIED','RESOURCE_EXHAUSTED','UNAVAILABLE','UNAUTHENTICATED','NOT_FOUND','INTERNAL','DEADLINE_EXCEEDED','invalid_request_error','insufficient_quota','rate_limit_exceeded','model_not_found','invalid_api_key','server_error'],true)) $details[]=(string)$v;
            }
        } elseif (isset($body['candidates'])) {
            $meta=$body['candidates'][0]['groundingMetadata'] ?? $body['candidates'][0]['grounding_metadata'] ?? [];
            $details[]='首个结果查询 '.count((array)($meta['webSearchQueries'] ?? $meta['web_search_queries'] ?? [])).' · 引用 '.count((array)($meta['groundingChunks'] ?? $meta['grounding_chunks'] ?? []));
        } elseif (isset($body['output'])) {
            $details[]='联网工具记录 '.count(array_filter((array)$body['output'],static fn($row)=>($row['type'] ?? '')==='web_search_call'));
        }
    }
    return implode(' · ',array_unique(array_merge([$stage,round($elapsed,2).'s / '.$limit.'s'],$details)));
}

function yh_search_record_request($label,$request) {
    $handle=null;
    $limit=0;
    $capture=static function($curl,$args,$url) use (&$handle,&$limit) {
        if (($args['method'] ?? '')!=='POST') return;
        $handle=$curl;
        $limit=(int)$args['timeout'];
    };
    add_action('http_api_curl',$capture,PHP_INT_MAX,3);
    $started=microtime(true);
    try {
        $reply=$request();
    } finally {
        remove_action('http_api_curl',$capture,PHP_INT_MAX);
    }
    $elapsed=microtime(true)-$started;
    $info=[];
    $errno=0;
    try {
        if ($handle instanceof CurlHandle || is_resource($handle)) {
            $info=curl_getinfo($handle) ?: [];
            $errno=curl_errno($handle);
            if (defined('CURLINFO_APPCONNECT_TIME_T')) $info['appconnect_time']=curl_getinfo($handle,CURLINFO_APPCONNECT_TIME_T)/1000000;
        }
        $line=yh_search_diagnose($reply,$info,$errno,$elapsed,$limit ?: '—');
        yh_search_trace($label.' · '.$line);
    } catch (Throwable $error) {
        yh_search_trace($label.' · '.round($elapsed,2).'s · 无法读取传输计时');
    }
    return $reply;
}

function yh_lead_discovery_sources() {
    return [
        'noon' => ['Noon UAE', ['noon.com']],
        'amazon' => ['Amazon.ae', ['amazon.ae']],
        'directories' => ['Dragon Mart / Beautyworld Dubai', ['dragonmart.ae', 'beautyworld-dubai.ae.messefrankfurt.com']],
        'web' => ['全网公开网页', []],
    ];
}

function yh_lead_discovery_key() {
    if (!yh_acq_discovery_enabled()) return false;
    $config = yh_lead_config();
    return $config['key'] ? yh_lead_decrypt($config) : false;
}

// Text-only relay output is a list of pointers, never evidence or verified contacts.
function yh_lead_text_pointers($payload,$domains,$parsed) {
    if (!is_wp_error($parsed) || !in_array($parsed->get_error_code(),['search_not_run','search_empty','search_redirect'],true)
        || !is_array($payload) || isset($payload['error']) || !empty($payload['promptFeedback']['blockReason'])) return $parsed;
    $parts=[];
    foreach ($payload['candidates'] ?? [] as $candidate) {
        if (!in_array($candidate['finishReason'] ?? 'STOP',['STOP','MAX_TOKENS'],true)) continue;
        foreach ($candidate['content']['parts'] ?? [] as $part) {
            if (empty($part['thought']) && is_string($part['text'] ?? null)) $parts[]=$part['text'];
        }
    }
    foreach ($payload['output'] ?? [] as $message) {
        if (($message['type'] ?? '')!=='message' || ($message['role'] ?? 'assistant')!=='assistant') continue;
        foreach ($message['content'] ?? [] as $part) {
            if (($part['type'] ?? '')==='output_text' && is_string($part['text'] ?? null)) $parts[]=$part['text'];
        }
    }
    if (!$parts) return $parsed;
    $text=html_entity_decode(substr(implode("\n",$parts),0,60000),ENT_QUOTES|ENT_HTML5,'UTF-8');
    preg_match_all('~https://[^\s<>"\x27\[\]()，。；、【】]+~iu',$text,$matches);
    $urls=[];
    foreach (array_slice($matches[0] ?? [],0,80) as $link) {
        $link=explode('#',rtrim($link,'.,;:!*'.chr(96)),2)[0];
        if (strlen($link)>2000 || str_contains($link,'\\') || preg_match('/[{}]/',$link)) continue;
        $url=yh_lead_web_url($link);
        if (!$url || !yh_lead_discovery_host_matches($url,$domains)) continue;
        $host=strtolower(wp_parse_url($url,PHP_URL_HOST));
        $path=trim(wp_parse_url($url,PHP_URL_PATH) ?? '','/');
        if (!preg_match('/^(?:[a-z0-9][a-z0-9-]*\.)+[a-z]{2,63}$/D',$host) || wp_parse_url($url,PHP_URL_PORT)
            || yh_lead_discovery_host_matches($url,['example.org','example.net','example.com','google.com','googleapis.com','localhost','invalid','test'])
            || preg_match('~(?:^|/)(?:search|login|signin|logout|cart|checkout|account|wp-admin)(?:/|$)~i',$path)
            || ($domains && (!$path || preg_match('~^[a-z]{2}(?:-[a-z]{2})?$~i',$path)))) continue;
        $urls[$url]=['url'=>$url,'title'=>$host,'unverified_link'=>true];
        if (count($urls)>=10) break;
    }
    yh_search_trace('正文链接 · 提取 '.count($matches[0] ?? []).' 条 · 符合来源限制 '.count($urls).' 条（待读取）');
    if (!$urls) return new WP_Error('search_empty','正文没有符合当前来源限制的链接，本轮跳过。');
    return array_values($urls);
}

function yh_lead_response_links($response,$domains) {
    if (is_wp_error($response)) return $response;
    return yh_lead_text_pointers($response,$domains,yh_lead_discovery_citations($response));
}

function yh_lead_discovery_request($query, $domains) {
    $config = yh_lead_config();
    $key = yh_lead_discovery_key();
    if (!$key || !$config['model'] || !yh_lead_api_url($config['url'])) {
        return new WP_Error('search_key', '请先保存并测试现有模型连接。');
    }
    $base = preg_replace('~/(?:chat/completions|responses)$~', '', $config['url']);
    $instruction = 'Include a full direct HTTPS URL in plain text for each result. Use live web search to find up to 10 candidate company pages or actual marketplace seller listings. Prioritize relevant product pages over roundups. Cite the exact page URLs in the response. Do not make up companies or links. Search criteria: ' . $query;
    if ($domains) {
        $instruction .= ' Cite pages only from these domains: ' . implode(', ', $domains) . '.';
    }
    $response = yh_search_record_request('Responses',static fn()=>wp_safe_remote_post($base . '/responses', [
        'headers' => ['Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'],
        'body' => wp_json_encode(['model' => $config['model'], 'input' => $instruction,
            'tools' => [['type' => 'web_search']], 'include' => ['web_search_call.action.sources']], JSON_UNESCAPED_UNICODE),
        'redirection' => 0, 'timeout' => 40, 'limit_response_size' => 450000,
    ]));
    if (is_wp_error($response)) {
        if (in_array($response->get_error_code(),['budget','expired'],true)) return $response;
        return new WP_Error('search_transport', '搜索服务连接失败或超时，请稍后重试。');
    }
    $code = (int)wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if ($code === 200 && is_array($data)) {
        return $data;
    }
    if ($code===200) return new WP_Error('search_format','Responses 返回内容无法解析。');
    return yh_lead_search_failure($code,'Responses');
}

function yh_lead_grounded_url($url) {
    if (!is_string($url)) return '';
    if (wp_parse_url($url, PHP_URL_HOST) !== 'vertexaisearch.cloud.google.com') return yh_lead_web_url($url);
    if (!preg_match('~^https://vertexaisearch\.cloud\.google\.com/grounding-api-redirect/[A-Za-z0-9_=-]+$~D', $url)) return '';
    $response = wp_safe_remote_get($url, ['timeout'=>3, 'redirection'=>0, 'limit_response_size'=>4096]);
    if (!in_array(wp_remote_retrieve_response_code($response), [301,302,303,307,308], true)) return '';
    return yh_lead_web_url((string)wp_remote_retrieve_header($response,'location'));
}

function yh_lead_gemini_sources($query, $domains) {
    $config = yh_lead_config();
    $base = preg_replace('~/(?:chat/completions|responses)$~', '', $config['url']);
    if (!str_starts_with($config['model'], 'gemini-') || !str_ends_with($base, '/v1')) {
        return new WP_Error('search_not_run', '模型未返回已完成的联网搜索记录。');
    }
    $prompt = 'For each result include the full direct HTTPS URL in plain text. No guesses. Use Google Search to locate product or wholesale pages. Return original sources for: ' . $query;
    if ($domains) $prompt .= ' Only use these websites: ' . implode(', ', $domains);
    $key=yh_lead_discovery_key();
    if (!$key) return new WP_Error('search_key','请检查模型连接。');
    $headers=['Content-Type'=>'application/json'];
    if (wp_parse_url($base,PHP_URL_HOST)==='generativelanguage.googleapis.com') $headers['x-goog-api-key']=$key;
    else $headers['Authorization']='Bearer '.$key;
    $response=yh_search_record_request('Gemini',static fn()=>wp_safe_remote_post(substr($base,0,-3).'/v1beta/models/'.rawurlencode($config['model']).':generateContent',[
        'headers'=>$headers,
        'body'=>wp_json_encode(['contents'=>[['parts'=>[['text'=>$prompt]]]],'tools'=>[['google_search'=>(object)[]]]]),
        'redirection'=>0,'timeout'=>36,'limit_response_size'=>450000,
    ]));
    if (is_wp_error($response)) {
        if (in_array($response->get_error_code(),['budget','expired'],true)) return $response;
        return new WP_Error('search_transport','Gemini 连接失败或超时。');
    }
    $code=(int)wp_remote_retrieve_response_code($response);
    if ($code!==200) return yh_lead_search_failure($code,'Gemini');
    $payload=json_decode(wp_remote_retrieve_body($response),true);
    return yh_lead_text_pointers($payload,$domains,yh_lead_grounded_results($payload,$domains));
}

function yh_lead_search_failure($code,$service) {
    $message=match ($code) {
        400,422=>'模型或联网工具参数不兼容',
        401=>'密钥验证失败',
        402=>'账户余额不足',
        403=>'服务商拒绝访问，请检查联网权限',
        404,405,501=>'当前接口不支持此请求，请核对地址和模型',
        429=>'已达到限额，请检查配额后再试',
        default=>'服务异常',
    };
    $retry=$code>=500 && $code!==501;
    return new WP_Error($retry?'search_temporary':'search_config',$service.' HTTP '.$code.' · '.$message.'。',$code);
}

function yh_lead_grounded_results($data,$domains) {
    if (!is_array($data)) return new WP_Error('search_format','Gemini 返回内容无法解析，请检查代理响应格式。');
    $chunks=[];
    $queried=false;
    if (isset($data['error'])) return new WP_Error('search_format','Gemini 返回错误对象，请检查代理和模型。');
    if (!empty($data['promptFeedback']['blockReason'])) return new WP_Error('search_blocked','服务商拦截了本次请求，请核对目标及关键词。');
    foreach (is_array($data['candidates'] ?? null) ? $data['candidates'] : [] as $candidate) {
        $meta=$candidate['groundingMetadata'] ?? $candidate['grounding_metadata'] ?? [];
        $queries=$meta['webSearchQueries'] ?? $meta['web_search_queries'] ?? [];
        $sources=$meta['groundingChunks'] ?? $meta['grounding_chunks'] ?? [];
        if (!is_array($queries) || !array_filter($queries,'is_string')) continue;
        $queried=true;
        if (is_array($sources)) foreach ($sources as $source) $chunks[]=$source;
    }
    if (!$queried) return new WP_Error('search_not_run','Gemini 未提供联网查询记录，请检查接口是否支持 Google Search 并透传来源。');
    if (!$chunks) return new WP_Error('search_empty','已执行联网查询，未返回可验证的网页来源。');
    $hits = [];
    $redirects=0;
    $resolved=0;
    $seen=[];
    foreach (array_slice($chunks,0,35) as $chunk) {
        $raw=$chunk['web']['uri'] ?? '';
        if (!is_string($raw) || !$raw || isset($seen[$raw])) continue;
        $seen[$raw]=true;
        if (wp_parse_url($raw,PHP_URL_HOST)==='vertexaisearch.cloud.google.com' && ++$redirects>10) continue;
        $url=yh_lead_grounded_url($raw);
        if ($url) $resolved++;
        if ($url && yh_lead_discovery_host_matches($url, $domains)) {
            $hits[$url]=['url'=>$url,'title'=>$chunk['web']['title'] ?? ''];
            if (count($hits)>=10) break;
        }
    }
    if ($redirects && !$resolved) return new WP_Error('search_redirect','Gemini 返回了引用，但来源跳转解析失败，请检查服务器访问 Google 来源链接的能力。');
    return array_values($hits) ?: new WP_Error('search_empty', 'Gemini 已联网，但没有可核验的指定来源链接。');
}

function yh_lead_discovery_citations($response) {
    $citations = $sources = [];
    $used_search = false;
    if (!is_array($response['output'] ?? null)) return new WP_Error('search_format','Responses 缺少 output，可能未透传联网记录。');
    foreach ($response['output'] as $item) {
        if (($item['type'] ?? '') === 'web_search_call' && (($item['status'] ?? '') === 'completed' || (!isset($item['status']) && !empty($item['action']['sources'])))) {
            $used_search = true;
            foreach ($item['action']['sources'] ?? [] as $source) {
                $sources[] = $source;
            }
        }
        foreach ($item['content'] ?? [] as $part) {
            foreach ($part['annotations'] ?? [] as $annotation) {
                if (($annotation['type'] ?? '') === 'url_citation') {
                    $citations[] = $annotation;
                }
            }
        }
    }
    if ($used_search && !$citations && !$sources) return new WP_Error('search_empty','Responses 已联网，但没有返回链接。');
    return $used_search ? array_merge($citations, $sources) : new WP_Error('search_not_run', '模型未返回已完成的联网搜索记录。');
}

function yh_lead_discovery_host_matches($url, $domains) {
    $host = strtolower(wp_parse_url($url, PHP_URL_HOST) ?? '');
    foreach ($domains as $domain) {
        if ($host === $domain || str_ends_with($host, '.' . $domain)) {
            return true;
        }
    }
    return !$domains;
}

function yh_lead_discovery_excerpt($value) {
    return sanitize_textarea_field(wp_check_invalid_utf8(substr($value, 0, 13500), true));
}

function yh_lead_public_address($url) {
    $parts = wp_parse_url(yh_lead_web_url($url));
    $host = strtolower($parts['host'] ?? '');
    if (($parts['scheme'] ?? '') !== 'https' || isset($parts['port']) ||
        !preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\.[a-z][a-z0-9-]*$/D', $host) || !wp_http_validate_url($url)) {
        return [];
    }
    $addresses = gethostbynamel($host);
    if (!$addresses) {
        return [];
    }
    foreach ($addresses as $address) {
        if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return [];
        }
    }
    return [$host, $addresses[0]];
}

function yh_lead_read_public_page($url) {
    if (!function_exists('curl_init') || !class_exists('DOMDocument')) {
        return new WP_Error('page_reader', '服务器缺少网页读取组件。');
    }
    $address = yh_lead_public_address($url);
    if (!$address) {
        return new WP_Error('page_url', '来源不是可读取的公开 HTTPS 网页。');
    }
    [$host, $ip] = $address;
    $body = '';
    $curl = curl_init($url);
    $protocol = defined('CURLOPT_PROTOCOLS_STR') ? [CURLOPT_PROTOCOLS_STR => 'https'] : [CURLOPT_PROTOCOLS => CURLPROTO_HTTPS];
    // Reuse the validated public address for the connection. Keep TLS host verification enabled.
    curl_setopt_array($curl, [
        CURLOPT_RESOLVE => ["$host:443:$ip"], CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 9, CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => 'YUHUA Lead Research (public pages)',
        CURLOPT_HTTPHEADER => ['Accept: text/html, application/xhtml+xml, text/plain'],
        CURLOPT_WRITEFUNCTION => static function ($handle, $chunk) use (&$body) {
            $remaining = max(0, 850000 - strlen($body));
            $body .= substr($chunk, 0, $remaining);
            return min($remaining, strlen($chunk));
        },
    ] + $protocol);
    curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $type = strtolower((string)curl_getinfo($curl, CURLINFO_CONTENT_TYPE));
    curl_close($curl);
    if ($status !== 200 || $body === '') {
        return new WP_Error('page_unavailable', '来源网页未返回可读内容' . ($status ? "（HTTP $status）" : '') . '。');
    }
    if (str_starts_with($type, 'text/plain')) {
        return yh_lead_discovery_excerpt($body);
    }
    if (!str_starts_with($type, 'text/html') && !str_starts_with($type, 'application/xhtml+xml')) {
        return new WP_Error('page_type', '来源格式不支持自动读取。');
    }

    $doc = new DOMDocument();
    if (!@$doc->loadHTML('<?xml encoding="UTF-8">' . $body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
        return new WP_Error('page_parse', '无法解析来源网页。');
    }
    $xpath = new DOMXPath($doc);
    foreach ($xpath->query('//script|//style|//noscript|//svg|//nav') as $node) {
        $node->parentNode->removeChild($node);
    }
    $core = $xpath->query('//main|//*[@id="dp"]|//article')->item(0) ?: $doc->getElementsByTagName('body')->item(0);
    $title = $doc->getElementsByTagName('title')->item(0)?->textContent ?? '';
    $main = preg_replace('/\s+/u', ' ', $core?->textContent ?? '') ?? '';
    $footer = preg_replace('/\s+/u', ' ', $doc->getElementsByTagName('footer')->item(0)?->textContent ?? '') ?? '';
    return yh_lead_discovery_excerpt($title . "\n" . substr(trim($main), 0, 11000) . "\n" . substr(trim($footer), 0, 1700));
}

function yh_lead_discover($input, $rules) {
    if (!yh_acq_discovery_enabled()) return new WP_Error('paused','搜索已暂停。');
    $market = sanitize_text_field($input['search_market'] ?? '');
    $keywords = sanitize_text_field($input['search_product'] ?? '');
    $source = $input['search_source'] ?? '';
    $channel = yh_lead_discovery_sources()[$source] ?? null;
    $fields = preg_split('/[，,、\r\n]+/u', sanitize_textarea_field($input['search_fields'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $fields = array_values(array_unique(array_filter(array_map('trim', $fields), 'strlen')));
    if (count($fields) > 6 || array_filter($fields, static fn($field) => strlen($field) > 100)) {
        return new WP_Error('search_fields', '每批最多指定 6 个补充字段，请用简短字段名。');
    }
    if (!$market || !$keywords || strlen($market) > 150 || strlen($keywords) > 300 || !$channel) {
        return new WP_Error('search_params', '请填写目标市场、产品关键词并选择来源。');
    }
    if (!yh_lead_config()['key']) {
        return new WP_Error('missing_api', '请先配置 AI 筛选模型。');
    }
    [$platform, $domains] = $channel;
    // Keep user text separate from the provider's site: operators.
    $query = str_replace([':', '"'], ' ', "$keywords $market");
    if ($source === 'web' || $source === 'directories') {
        $query .= ' wholesaler distributor trading supplier';
    }
    if ($domains) {
        $query .= ' ' . implode(' OR ', array_map(static fn($domain) => 'site:' . $domain, $domains));
    }
    $response = apply_filters('yh_lead_search_response',null,$query,$domains);
    if ($response!==null) {
        $hits=yh_lead_response_links($response,$domains);
    } else {
        $config=yh_lead_config();
        $native=str_starts_with($config['model'],'gemini-') && preg_match('~/v1(?:/(?:chat/completions|responses))?$~D',$config['url']);
        $use_native=$native && empty($input['prefer_responses']);
        if ($use_native) {
            $hits=yh_lead_gemini_sources($query,$domains);
        } else {
            $response=yh_lead_discovery_request($query,$domains);
            $hits=yh_lead_response_links($response,$domains);
        }
        if ($native && is_wp_error($hits) && in_array($hits->get_error_code(),['search_not_run','search_format','search_config','search_redirect','search_transport','search_temporary'],true)
            && !in_array($hits->get_error_data(),[401,402,403,429],true)) {
            $first=$hits;
            if ($use_native) {
                $response=yh_lead_discovery_request($query,$domains);
                $hits=yh_lead_response_links($response,$domains);
            } else {
                $hits=yh_lead_gemini_sources($query,$domains);
            }
            if (is_wp_error($hits) && !in_array($hits->get_error_code(),['budget','expired'],true)) {
                $hits=new WP_Error('search_unavailable',$first->get_error_message().' '.$hits->get_error_message());
            } elseif (!is_wp_error($hits)) {
                $use_native=!$use_native;
            }
        }
        $provider=$use_native?'gemini':'responses';
    }
    if (is_wp_error($hits)) {
        return $hits;
    }
    $rows = [];
    $distinct = [];
    foreach ($hits as $hit) {
        if (!is_array($hit) || !is_string($hit['url'] ?? null)) {
            continue;
        }
        $url = yh_lead_web_url($hit['url']);
        if (!$url || !yh_lead_discovery_host_matches($url, $domains)) {
            continue;
        }
        $url_key = explode('#', $url, 2)[0];
        if (isset($distinct[$url_key])) {
            continue;
        }
        $distinct[$url_key] = true;
        if (count($rows) >= 10) {
            continue;
        }
        $title = is_string($hit['title'] ?? null) ? sanitize_text_field(wp_check_invalid_utf8(substr($hit['title'], 0, 390), true)) : '';
        $rows[$url_key] = [
            'unverified_link'=>!empty($hit['unverified_link']),
            'name' => $title ?: $url, 'website' => '', 'state' => 'pending', 'discovery' => true,
            'sources' => [['platform' => $platform, 'url' => $url_key, 'excerpt' => '']],
        ];
    }
    if (!$rows) {
        return new WP_Error('search_empty', '没有找到符合来源条件的网页，请尝试更具体的产品词或切换来源。');
    }
    $rules['markets'] = $market;
    return ['rules' => $rules, 'version' => yh_lead_rule_version($rules), 'rows' => array_values($rows),
        'search' => ['provider'=>$provider ?? 'external'] + compact('market', 'keywords', 'platform', 'query', 'fields') + ['hits' => count($distinct)]];
}

function yh_lead_discovery_fetch(&$row) {
    $source = &$row['sources'][0];
    if (!$source['excerpt']) {
        $result = yh_lead_read_public_page($source['url']);
        if (!is_wp_error($result)) {
            $source['excerpt'] = $result;
        }
        if (!$source['excerpt']) {
            $row['discovery_note'] = is_wp_error($result) ? $result->get_error_message() : '网页没有可提取的原文。';
        }
    }
}

function yh_lead_discovered_identity($raw, $row) {
    $company = is_array($raw['company'] ?? null) ? $raw['company'] : [];
    $name = is_string($company['name'] ?? null) ? sanitize_text_field($company['name']) : '';
    $proof = yh_lead_evidence($company, $row['sources']);
    if (!$proof || $name === '' || strlen($name) > 260 || !str_contains(yh_lead_fold($proof['quote']), yh_lead_fold($name))) {
        return [];
    }
    $owned = ($company['company_site'] ?? false) === true;
    $host = strtolower(wp_parse_url($proof['url'], PHP_URL_HOST) ?? '');
    $website = $owned && !yh_lead_shared_site($proof['url']) ? 'https://' . $host : '';
    // A marketplace display name identifies a store only within the same platform.
    $key = ($website ? 'web:' : 'store:') . preg_replace('/^www\./', '', $host) . ($website ? '' : ':' . yh_lead_fold($name));
    return compact('name', 'website', 'key');
}

function yh_lead_merge_discovered(&$rows, $index) {
    $row = $rows[$index];
    if (empty($row['discovery_key'])) {
        return;
    }
    foreach ($rows as $other => $previous) {
        if ($other === $index || !empty($previous['duplicate_of']) || ($previous['discovery_key'] ?? '') !== $row['discovery_key']) {
            continue;
        }
        $ranks = ['priority' => 3, 'review' => 2, 'excluded' => 1];
        $keep = !empty($previous['reviews']) || ($ranks[$previous['state']] ?? 0) >= ($ranks[$row['state']] ?? 0) ? $other : $index;
        $duplicate = $keep === $index ? $other : $index;
        // Append evidence so the winning record's source indexes stay valid.
        $rows[$keep]['sources'] = array_merge($rows[$keep]['sources'], $rows[$duplicate]['sources']);
        $rows[$duplicate]['duplicate_of'] = $keep + 1;
        return;
    }
}

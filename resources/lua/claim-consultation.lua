local offer = redis.call('GET', KEYS[1])
if offer ~= ARGV[1] then return 0 end
local remaining = redis.call('PTTL', KEYS[1])
if remaining <= 0 then return 0 end
if redis.call('SET', KEYS[2], ARGV[2], 'NX', 'PX', math.min(remaining, 4000)) then
    return 1
end
return 2

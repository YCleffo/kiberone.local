export const VERTEX_SHADER = `
attribute vec2 position;
void main() {
    gl_Position = vec4(position, 0.0, 1.0);
}
`

export const FRAGMENT_SHADER = `
precision highp float;

uniform float uTime;
uniform vec3 uResolution;
uniform float uSpeed;
uniform float uInnerLines;
uniform float uOuterLines;
uniform float uWarpIntensity;
uniform float uRotation;
uniform float uEdgeFadeWidth;
uniform float uColorCycleSpeed;
uniform float uBrightness;
uniform vec3 uColor1;
uniform vec3 uColor2;
uniform vec3 uColor3;
uniform vec2 uMouse;
uniform float uMouseInfluence;
uniform float uRefractionRadius;
uniform float uRefractionStrength;
uniform float uRefractionFalloff;
uniform bool uEnableMouse;
uniform float uBassEffect;
uniform float uBassPulse;
uniform float uBeatWarp;
uniform float uDPR;

#define HALF_PI 1.5707963
#define TWO_PI 6.2831853

float hashF(float n) {
  return fract(sin(n * 127.1) * 43758.5453123);
}

float smoothNoise(float x) {
    float i = floor(x);
    float f = fract(x);
    float u = f * f * (3.0 - 2.0 * f);
    return mix(hashF(i), hashF(i + 1.0), u);
}

float displaceA(float coord, float t) {
    float result = sin(coord * 2.123) * 0.2;
    result += sin(coord * 3.234 + t * 4.345) * 0.1;
    result += sin(coord * 0.589 + t * 0.934) * 0.5;
    return result;
}

float displaceB(float coord, float t) {
    float result = sin(coord * 1.345) * 0.3;
    result += sin(coord * 2.734 + t * 3.345) * 0.2;
    result += sin(coord * 0.189 + t * 0.934) * 0.3;
    return result;
}

vec2 rotate2D(vec2 p, float angle) {
    float c = cos(angle);
    float s = sin(angle);
    return vec2(p.x * c - p.y * s, p.x * s + p.y * c);
}

vec2 patternField(vec2 coords, float halfT, float fullT) {
    float warpAx = coords.x + displaceA(coords.y, halfT) * uWarpIntensity;
    float warpAy = coords.y - displaceA(coords.x * cos(fullT) * 1.235, halfT) * uWarpIntensity;
    float warpBx = coords.x + displaceB(coords.y, halfT) * uWarpIntensity;
    float warpBy = coords.y - displaceB(coords.x * sin(fullT) * 1.235, halfT) * uWarpIntensity;

    vec2 fieldA = vec2(warpAx, warpAy);
    vec2 fieldB = vec2(warpBx, warpBy);
    return mix(fieldA, fieldB, mix(fieldA, fieldB, 0.5));
}

vec2 patternTangent(vec2 coords, float halfT, float fullT) {
    float eps = 0.006;
    float x1 = patternField(coords + vec2(eps, 0.0), halfT, fullT).y;
    float x0 = patternField(coords - vec2(eps, 0.0), halfT, fullT).y;
    float y1 = patternField(coords + vec2(0.0, eps), halfT, fullT).y;
    float y0 = patternField(coords - vec2(0.0, eps), halfT, fullT).y;
    vec2 normal = vec2(x1 - x0, y1 - y0);
    float normalLen = length(normal);
    if (normalLen < 0.00001) {
        normal = vec2(0.0, 1.0);
    } else {
        normal /= normalLen;
    }
    return normalize(vec2(-normal.y, normal.x));
}

vec2 bendAlongPattern(vec2 coords, vec2 pixelCoords, vec2 pixelMouse, float halfT, float fullT, float influence) {
    float safeDpr = max(uDPR, 0.001);
    vec2 deltaCss = (pixelCoords - pixelMouse) / safeDpr;
    float dist = length(deltaCss);

    float radius = max(uRefractionRadius, 1.0);
    float maxDist = radius * max(uRefractionFalloff, 1.0);

    if (influence <= 0.001 || dist >= maxDist) {
        return coords;
    }

    float fade = 1.0 - smoothstep(radius * 0.18, maxDist, dist);
    vec2 deltaCoords = rotate2D((pixelCoords - pixelMouse) / uResolution.xy * 2.0, uRotation);
    vec2 tangent = patternTangent(coords, halfT, fullT);
    vec2 normal = vec2(-tangent.y, tangent.x);
    float flowPos = dot(deltaCoords, tangent);
    float lanePos = dot(deltaCoords, normal);

    float r2 = dist * dist;
    float R2 = radius * radius;
    float warp = R2 / (r2 + R2 * 0.28);

    float strength = warp * influence * fade * uRefractionStrength;
    float softened = 1.0 - exp(-strength / 0.72);

    float laneWarp = 0.58 * softened;
    float flowWarp = 0.16 * softened;
    float tangentSlide = -lanePos * 0.24 * softened;

    float lanePosWarped = lanePos * (1.0 - laneWarp);
    float flowPosWarped = flowPos * (1.0 + flowWarp) + tangentSlide;

    vec2 warpedDelta = tangent * flowPosWarped + normal * lanePosWarped;
    return coords + (warpedDelta - deltaCoords);
}

void main() {
    vec2 pixelCoords = gl_FragCoord.xy;
    vec2 pixelMouse = uMouse * uResolution.xy;

    vec2 coords = pixelCoords / uResolution.xy;
    coords = coords * 2.0 - 1.0;

    // Smooth beat breathing: gentle scale swell under bass. Keep this smooth: visible shaking is too harsh.
    coords *= 1.0 + uBassPulse * 0.005;
    if (uBassEffect > 0.0) {
        coords *= 1.0 + uBassEffect * 0.003;
    }

    coords = rotate2D(coords, uRotation);

    float halfT = uTime * uSpeed * 0.5;
    float fullT = uTime * uSpeed;

    if (uEnableMouse && uMouseInfluence > 0.0) {
        coords = bendAlongPattern(coords, pixelCoords, pixelMouse, halfT, fullT, uMouseInfluence);
    }

    // Beat-synced lens warp: the same refraction family as the mouse effect,
    // but the "lens" drifts on its own and swells with the bass, so the waves
    // float on the beat without harsh jitter.
    if (uBeatWarp > 0.001) {
        float beatT = uTime * 0.3;
        vec2 beatOrbit = vec2(cos(beatT), sin(beatT * 0.77)) * 0.22;
        vec2 pixelBeatMouse = (vec2(0.5) + beatOrbit * 0.5) * uResolution.xy;
        coords = bendAlongPattern(coords, pixelCoords, pixelBeatMouse, halfT, fullT, uBeatWarp);
    }

    vec2 blended = patternField(coords, halfT, fullT);

    float fadeTop = smoothstep(uEdgeFadeWidth, uEdgeFadeWidth + 0.4, blended.y);
    float fadeBottom = smoothstep(-uEdgeFadeWidth, -(uEdgeFadeWidth + 0.4), blended.y);
    float vMask = 1.0 - max(fadeTop, fadeBottom);

    float tileCount = mix(uOuterLines, uInnerLines, vMask);
    float scaledY = blended.y * tileCount;
    float centerMask = 1.0 - smoothstep(0.16, 1.05, length(blended * vec2(0.72, 1.12)));
    float bassDrive = clamp(uBassPulse * 0.8, 0.0, 1.0) * centerMask;
    float nY = smoothNoise(abs(scaledY));

    float ridge = pow(
        step(abs(nY - blended.x) * 2.0, HALF_PI) * cos(2.0 * (nY - blended.x)),
        5.0
    );

    float lines = 0.0;
    for (float i = 1.0; i < 3.0; i += 1.0) {
        lines += pow(max(fract(scaledY), fract(-scaledY)), i * 2.0);
    }

    float pattern = vMask * lines;

    float cycleT = fullT * uColorCycleSpeed;
    float lum = (pattern + lines * ridge) * (cos(blended.y + cycleT * 0.5) * 0.5 + 1.0);
    // Smooth beat breathing: gentle center glow swell instead of geometry shake.
    lum *= 1.0 + bassDrive * 0.22;

    vec3 baseColor = (uColor1 + uColor2 + uColor3) / 3.0;
    vec3 col = lum * baseColor * uBrightness;
    float alpha = clamp(length(col), 0.0, 1.0);

    gl_FragColor = vec4(col * alpha, alpha);
}
`


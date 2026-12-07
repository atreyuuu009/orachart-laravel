/* ------------------------------------------------------------------ *
 * Dental Chart — interactive FDI tooth viewer
 *
 * Loads a glTF dental model (split into per-tooth meshes named FDI_xx),
 * adds projected FDI number badges, a hover/selection tooltip, a soft
 * rim highlight, and a shader-driven "see-through gum" window that
 * reveals the root of the focused tooth.
 * ------------------------------------------------------------------ */
(function () {
  'use strict';

  /* ---------------------------------------------------------------- *
   * Tooth nomenclature
   * ---------------------------------------------------------------- */

  var TYPES = [
    '',
    'central incisor',
    'lateral incisor',
    'canine',
    'first premolar',
    'second premolar',
    'first molar',
    'second molar',
    'third molar'
  ];

  var QUADRANTS = {
    1: { name: 'Upper right', short: 'UR' },
    2: { name: 'Upper left', short: 'UL' },
    3: { name: 'Lower left', short: 'LL' },
    4: { name: 'Lower right', short: 'LR' }
  };

  function toothInfo(fdi) {
    var q = Math.floor(fdi / 10);
    var t = fdi % 10;
    var quad = QUADRANTS[q] || QUADRANTS[1];
    return {
      fdi: fdi,
      quadrant: q,
      type: t,
      quadrantName: quad.name,
      quadrantShort: quad.short,
      name: quad.name + ' ' + (TYPES[t] || 'tooth'),
      typeName: TYPES[t] || 'tooth'
    };
  }

  /* The 15 conditions / treatments of the odontogram. Recorded findings are
   * mapped onto these overlays (see FINDING_TREATMENT); `group` mirrors the
   * condition/treatment split of odo_condition_codes. */
  var TREATMENTS = {
    caries: {
      name: 'Caries / decay', short: 'Caries',
      color: '#e5484d', ink: '#ffffff', group: 'condition'
    },
    fractured: {
      name: 'Fractured tooth', short: 'Fractured',
      color: '#f08c2e', ink: '#3a1c00', group: 'condition'
    },
    impacted: {
      name: 'Impacted tooth', short: 'Impacted',
      color: '#8b5cf6', ink: '#ffffff', group: 'condition'
    },
    missing: {
      name: 'Missing tooth', short: 'Missing',
      color: '#4b5563', ink: '#ffffff', group: 'condition'
    },
    mobility: {
      name: 'Mobility', short: 'Mobility',
      color: '#eab308', ink: '#3a2a00', group: 'condition'
    },
    unerupted: {
      name: 'Unerupted tooth', short: 'Unerupted',
      color: '#9ca3af', ink: '#1f2937', group: 'condition'
    },
    bridge: {
      name: 'Bridge', short: 'Bridge',
      color: '#a16207', ink: '#ffffff', group: 'treatment'
    },
    crown: {
      name: 'Crown', short: 'Crown',
      color: '#d7a33a', ink: '#3a2800', group: 'treatment'
    },
    extraction: {
      name: 'Extracted', short: 'Extracted',
      color: '#1f2937', ink: '#ffffff', group: 'treatment'
    },
    filling: {
      name: 'Filling / restoration', short: 'Filling',
      color: '#64748b', ink: '#ffffff', group: 'treatment'
    },
    implant: {
      name: 'Implant', short: 'Implant',
      color: '#16a34a', ink: '#ffffff', group: 'treatment'
    },
    braces: {
      name: 'Orthodontic braces', short: 'Braces',
      color: '#1d4ed8', ink: '#ffffff', group: 'treatment'
    },
    rootcanal: {
      name: 'Root canal treatment', short: 'Root canal',
      color: '#dc2626', ink: '#ffffff', group: 'treatment'
    },
    sealant: {
      name: 'Sealant', short: 'Sealant',
      color: '#0d9488', ink: '#ffffff', group: 'treatment'
    },
    veneer: {
      name: 'Veneer', short: 'Veneer',
      color: '#14b8a6', ink: '#062f2b', group: 'treatment'
    },
    babytooth: {
      name: 'Baby tooth', short: 'Baby tooth',
      color: '#ff1493', ink: '#ffffff', group: 'condition'
    }
  };

  /* Maps the odontogram's condition codes (odo_condition_codes.code) onto the
   * procedural overlays above, so recorded findings render as 3D treatments.
   * When a tooth carries several findings only the highest-priority one is
   * shown; braces are jaw-level and handled separately in setFindings. */
  var FINDING_TREATMENT = {
    CARIES: 'caries',
    FRACTURE: 'fractured',
    MISSING: 'missing',
    IMPACTED: 'impacted',
    UNERUPTED: 'unerupted',
    MOBILITY: 'mobility',
    FILLING: 'filling',
    SEALANT: 'sealant',
    CROWN: 'crown',
    BRIDGE: 'bridge',
    RCT: 'rootcanal',
    EXTRACTED: 'extraction',
    IMPLANT: 'implant',
    VENEER: 'veneer',
    BRACES: 'braces',
    BABY_TOOTH: 'babytooth'
  };

  var TREATMENT_PRIORITY = [
    'babytooth', 'extraction', 'missing', 'implant', 'crown', 'rootcanal', 'bridge',
    'impacted', 'unerupted', 'mobility', 'caries', 'fractured',
    'veneer', 'sealant', 'filling'
  ];

  /* Primary (baby) teeth are not in the 3D model, so a BABY_TOOTH finding on
   * tooth 51-85 highlights the permanent tooth sitting at that position:
   * primary quadrant 5-8 maps to permanent 1-4, and the five primary slots
   * map onto permanent slots 1,2,3,5,6 (baby molars sit where the premolars
   * and first molars will erupt). */
  var BABY_QUAD_MAP = { 5: 1, 6: 2, 7: 3, 8: 4 };
  var BABY_SLOT_MAP = { 1: 1, 2: 2, 3: 3, 4: 5, 5: 6 };

  function guideFdi(primaryFdi) {
    var q = Math.floor(primaryFdi / 10);
    var n = primaryFdi % 10;
    return (BABY_QUAD_MAP[q] || q) * 10 + (BABY_SLOT_MAP[n] || n);
  }


  /* ---------------------------------------------------------------- *
   * DOM handles
   * ---------------------------------------------------------------- */

  var app = document.getElementById('app');
  var stage = document.getElementById('stage');
  var labelsLayer = document.getElementById('labels');
  var leaders = document.getElementById('leaders');
  var tooltip = document.getElementById('tooltip');
  var loaderEl = document.getElementById('loader');
  var loaderText = document.getElementById('loader-text');
  var loaderBar = document.getElementById('loader-bar');
  var openRange = document.getElementById('open-range');

  var SVG_NS = 'http://www.w3.org/2000/svg';

  /* ---------------------------------------------------------------- *
   * Renderer / scene / camera
   * ---------------------------------------------------------------- */

  var renderer = new THREE.WebGLRenderer({
    antialias: true,
    alpha: true,
    powerPreference: 'high-performance'
  });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.outputEncoding = THREE.sRGBEncoding;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 0.8;
  renderer.setClearColor(0x000000, 0);
  stage.appendChild(renderer.domElement);

  var scene = new THREE.Scene();
  var camera = new THREE.PerspectiveCamera(32, 1, 0.1, 600);
  camera.position.set(0, 0, 12);

  // Soft studio reflections (optional — the viewer works without them).
  try {
    if (THREE.RoomEnvironment && THREE.PMREMGenerator) {
      var pmrem = new THREE.PMREMGenerator(renderer);
      var envScene = new THREE.RoomEnvironment();
      scene.environment = pmrem.fromScene(envScene, 0.05).texture;
      pmrem.dispose();
      envScene.traverse(function (o) {
        if (o.geometry) o.geometry.dispose();
        if (o.material) o.material.dispose();
      });
    }
  } catch (err) {
    /* environment is a nicety, not a requirement */
  }

  scene.add(new THREE.HemisphereLight(0xffffff, 0xd7dee7, 0.24));

  var keyLight = new THREE.DirectionalLight(0xffffff, 0.95);
  keyLight.position.set(-6, 8, 10);
  scene.add(keyLight);

  var fillLight = new THREE.DirectionalLight(0xdfeaff, 0.28);
  fillLight.position.set(9, 3, 7);
  scene.add(fillLight);

  var rimLight = new THREE.DirectionalLight(0xffffff, 0.4);
  rimLight.position.set(3, 7, -11);
  scene.add(rimLight);

  var controls = new THREE.OrbitControls(camera, renderer.domElement);
  controls.enableDamping = true;
  controls.dampingFactor = 0.08;
  controls.rotateSpeed = 0.82;
  controls.zoomSpeed = 0.9;
  controls.panSpeed = 0.7;
  controls.screenSpacePanning = true;
  controls.enablePan = true;

  /* ---------------------------------------------------------------- *
   * State
   * ---------------------------------------------------------------- */

  var state = {
    root: null,
    upper: null,
    lower: null,
    tongue: null,
    gums: [],
    teeth: [],
    byFdi: new Map(),

    selected: null,
    hovered: null,
    onSelect: null,
    pendingFindings: null,

    showLabels: true,
    showGums: true,
    jawMode: 'both',

    braces: { upper: false, lower: false },
    braceGroups: { upper: null, lower: null },
    braceBrackets: { upper: new Map(), lower: new Map() },

    openValue: 0.62,
    openTarget: 0.62,
    openMaxWorld: 1,
    lowerBase: new THREE.Vector3(),
    lowerDownLocal: new THREE.Vector3(),

    modelCenter: new THREE.Vector3(),
    baseCenter: new THREE.Vector3(),
    modelSize: new THREE.Vector3(),
    home: null,
    tween: null,

    ready: false,
    labelOffset: 36,
    lastTime: 0,
    treatTime: 0
  };

  var fadeUniforms = {
    uFadeCenter: { value: [new THREE.Vector3(), new THREE.Vector3()] },
    uFadeRadius: { value: [1, 1] },
    uFadeAmount: { value: [0, 0] }
  };

  /* ---------------------------------------------------------------- *
   * Loading
   * ---------------------------------------------------------------- */

  var gltfLoader = new THREE.GLTFLoader();

  function base64ToArrayBuffer(base64) {
    var binary = atob(base64);
    var len = binary.length;
    var bytes = new Uint8Array(len);
    for (var i = 0; i < len; i++) bytes[i] = binary.charCodeAt(i);
    return bytes.buffer;
  }

  function showError(err) {
    console.error(err);
    loaderEl.classList.add('error');
    loaderEl.classList.remove('done');
    loaderText.textContent = 'Could not load the dental model. Make sure assets/teeth_fdi.glb is next to this page.';
  }

  function startLoading() {
    if (window.MODEL_B64) {
      var buffer = base64ToArrayBuffer(window.MODEL_B64);
      gltfLoader.parse(buffer, '', onModel, showError);
    } else {
      gltfLoader.load(
        window.MODEL_URL || 'assets/teeth_fdi.glb',
        onModel,
        function (evt) {
          if (evt && evt.total) {
            var pct = Math.max(2, Math.round((evt.loaded / evt.total) * 100));
            loaderBar.style.width = pct + '%';
            loaderText.textContent = 'Downloading dental model… ' + pct + '%';
          }
        },
        showError
      );
    }
  }

  /* ---------------------------------------------------------------- *
   * Gum fade shader
   * ---------------------------------------------------------------- */

  function applyGumFade(material) {
    material.transparent = true;
    material.depthWrite = true;
    material.envMapIntensity = 0.35;
    material.needsUpdate = true;

    material.onBeforeCompile = function (shader) {
      shader.uniforms.uFadeCenter = fadeUniforms.uFadeCenter;
      shader.uniforms.uFadeRadius = fadeUniforms.uFadeRadius;
      shader.uniforms.uFadeAmount = fadeUniforms.uFadeAmount;

      shader.vertexShader =
        'varying vec3 vFadeWorld;\n' +
        shader.vertexShader.replace(
          '#include <begin_vertex>',
          '#include <begin_vertex>\n' +
          '  vFadeWorld = (modelMatrix * vec4(transformed, 1.0)).xyz;'
        );

      shader.fragmentShader =
        'varying vec3 vFadeWorld;\n' +
        'uniform vec3 uFadeCenter[2];\n' +
        'uniform float uFadeRadius[2];\n' +
        'uniform float uFadeAmount[2];\n' +
        shader.fragmentShader.replace(
          '#include <dithering_fragment>',
          '#include <dithering_fragment>\n' +
          '  float gumFade = 1.0;\n' +
          '  for (int i = 0; i < 2; i++) {\n' +
          '    float d = distance(vFadeWorld, uFadeCenter[i]);\n' +
          '    gumFade *= 1.0 - uFadeAmount[i] * 0.9 * (1.0 - smoothstep(uFadeRadius[i] * 0.3, uFadeRadius[i], d));\n' +
          '  }\n' +
          '  gl_FragColor.a *= gumFade;'
        );
    };
  }

  /* ---------------------------------------------------------------- *
   * Model setup
   * ---------------------------------------------------------------- */

  function onModel(gltf) {
    var root = gltf.scene;
    state.root = root;
    scene.add(root);

    var upper = null;
    var lower = null;
    var tongue = null;
    var gums = [];
    var crowns = [];
    var rootsByFdi = new Map();

    root.traverse(function (o) {
      var name = o.name || '';

      if (name === 'Upper_Jaw') { upper = o; return; }
      if (name === 'Lower_Jaw') { lower = o; return; }
      if (name === 'Tongue') { tongue = o; return; }
      if (name === 'Upper_Gums' || name === 'Lower_Gums' || name === 'Lower_Gums_Small') {
        gums.push(o);
        return;
      }

      var rootMatch = /^FDI_(\d\d)_root$/.exec(name);
      if (rootMatch) {
        rootsByFdi.set(parseInt(rootMatch[1], 10), o);
        return;
      }

      var crownMatch = /^FDI_(\d\d)$/.exec(name);
      if (crownMatch) {
        crowns.push({ mesh: o, fdi: parseInt(crownMatch[1], 10) });
      }
    });

    state.upper = upper;
    state.lower = lower;
    state.tongue = tongue;
    state.gums = gums;

    // Gum material: shared by all gum meshes, so patch it once per material.
    var gumMaterials = new Set();
    gums.forEach(function (m) {
      if (m.isMesh && m.material) gumMaterials.add(m.material);
    });
    gumMaterials.forEach(applyGumFade);

    root.updateMatrixWorld(true);

    /* ----- build tooth records ----- */

    var up = new THREE.Vector3(0, 1, 0);
    var tmpScale = new THREE.Vector3();

    crowns.forEach(function (entry) {
      var mesh = entry.mesh;
      var fdi = entry.fdi;
      var info = toothInfo(fdi);

      if (!mesh.isMesh || !mesh.geometry) return;

      mesh.material = mesh.material.clone();
      mesh.material.emissive = new THREE.Color(0x74adff);
      mesh.material.emissiveIntensity = 0;
      mesh.material.envMapIntensity = 0.4;
      mesh.material.color.setHex(0xf7f0e4);

      mesh.geometry.computeBoundingBox();
      var bb = mesh.geometry.boundingBox;
      var centerLocal = bb.getCenter(new THREE.Vector3());
      var sizeLocal = bb.getSize(new THREE.Vector3());
      var worldCenter = mesh.localToWorld(centerLocal.clone());
      var scale = mesh.getWorldScale(tmpScale).x;
      var radius = 0.5 * sizeLocal.length() * scale;

      /* soft fresnel rim that appears on hover / selection */
      var shellMaterial = new THREE.ShaderMaterial({
        uniforms: {
          uColor: { value: new THREE.Color(0x5b9dff) },
          uIntensity: { value: 0 }
        },
        vertexShader: [
          'varying vec3 vN;',
          'varying vec3 vV;',
          'void main() {',
          '  vec4 mv = modelViewMatrix * vec4(position, 1.0);',
          '  vN = normalize(normalMatrix * normal);',
          '  vV = normalize(-mv.xyz);',
          '  gl_Position = projectionMatrix * mv;',
          '}'
        ].join('\n'),
        fragmentShader: [
          'uniform vec3 uColor;',
          'uniform float uIntensity;',
          'varying vec3 vN;',
          'varying vec3 vV;',
          'void main() {',
          '  float rim = 1.0 - abs(dot(normalize(vN), normalize(vV)));',
          '  rim = pow(rim, 2.2);',
          '  gl_FragColor = vec4(uColor, rim * uIntensity * 0.85);',
          '}'
        ].join('\n'),
        transparent: true,
        blending: THREE.NormalBlending,
        depthWrite: false,
        side: THREE.BackSide
      });

      var shell = new THREE.Mesh(mesh.geometry, shellMaterial);
      shell.scale.setScalar(1.035);
      shell.renderOrder = 4;
      shell.frustumCulled = false;
      shell.raycast = function () {};
      shell.visible = false;
      mesh.add(shell);

      /* root: hidden until the tooth is focused */
      var rootMesh = rootsByFdi.get(fdi);
      var rootCenterLocal = null;
      var rootRadiusWorld = 0;

      if (rootMesh && rootMesh.isMesh && rootMesh.geometry) {
        rootMesh.geometry.computeBoundingBox();
        var rbb = rootMesh.geometry.boundingBox;
        rootCenterLocal = rbb.getCenter(new THREE.Vector3());
        var rsize = rbb.getSize(new THREE.Vector3());
        rootRadiusWorld = 0.5 * rsize.length() * rootMesh.getWorldScale(tmpScale).x * 2.2;

        rootMesh.material = rootMesh.material.clone();
        rootMesh.material.color.setHex(0xc2a46b);
        rootMesh.material.roughness = 0.75;
        rootMesh.material.transparent = true;
        rootMesh.material.opacity = 0;
        rootMesh.material.depthWrite = true;
        rootMesh.material.envMapIntensity = 0.25;
        rootMesh.renderOrder = -1; // draw before the see-through gums
        rootMesh.visible = false;
      }

      var tooth = {
        fdi: fdi,
        info: info,
        mesh: mesh,
        shell: shell,
        root: rootMesh || null,
        rootCenterLocal: rootCenterLocal,
        rootRadiusWorld: rootRadiusWorld,
        centerLocal: centerLocal.clone(),
        jaw: fdi < 30 ? 'upper' : 'lower',
        worldCenter: worldCenter,
        outward: new THREE.Vector3(0, 0, 1),
        radius: radius,
        baseColor: new THREE.Color(0xf7f0e4),
        baseEnv: 0.4,
        treatment: null,
        findings: [],
        transformOrig: {
          position: mesh.position.clone(),
          quaternion: mesh.quaternion.clone(),
          scale: mesh.scale.clone(),
          visible: mesh.visible,
          opacity: mesh.material.opacity,
          transparent: mesh.material.transparent
        },
        fx: {
          crown: null, crownT: 0, crownRest: null, crownSlide: null,
          filling: null, fillT: 0,
          implant: null, implantT: 0,
          marker: null, markerT: 0,
          extractT: 0,
          colorTo: null, envTo: null,
          xform: null,
          mob: null,
          ghost: null,
          caries: null, cariesT: 0,
          fracture: null, fractureT: 0,
          veneer: null, veneerT: 0,
          sealant: null, sealantT: 0,
          rootcanal: null, rcT: 0,
          bridge: null, bridgeT: 0,
          bridgeMats: null
        },
        glow: 0,
        labelEl: null,
        leaderGroup: null,
        lineEl: null,
        dotEl: null,
        screen: { x: 0, y: 0, bx: 0, by: 0, alpha: 0, on: false }
      };

      mesh.userData.tooth = tooth;
      createLabel(tooth);

      state.teeth.push(tooth);
      state.byFdi.set(fdi, tooth);
    });

    /* ----- outward direction of every tooth (for label facing) ----- */

    ['upper', 'lower'].forEach(function (jaw) {
      var list = state.teeth.filter(function (t) { return t.jaw === jaw; });
      if (!list.length) return;

      var center = new THREE.Vector3();
      list.forEach(function (t) { center.add(t.worldCenter); });
      center.divideScalar(list.length);

      list.forEach(function (t) {
        var out = t.worldCenter.clone().sub(center);
        out.y = 0;
        if (out.lengthSq() < 1e-8) out.set(0, 0, 1);
        t.outward.copy(out.normalize());
      });
    });

    /* ----- jaw opening setup ----- */

    var parentInv = new THREE.Matrix4().copy(lower.parent.matrixWorld).invert();
    var worldPos = new THREE.Vector3().setFromMatrixPosition(lower.matrixWorld);
    var localA = worldPos.clone().applyMatrix4(parentInv);
    var localB = worldPos.clone().add(new THREE.Vector3(0, -1, 0)).applyMatrix4(parentInv);

    state.lowerBase.copy(lower.position);
    state.lowerDownLocal.copy(localB.sub(localA)); // one world unit downwards, in jaw-local space

    /* ----- model bounds + camera framing ----- */

    var box = new THREE.Box3().setFromObject(root);
    var center = box.getCenter(new THREE.Vector3());
    var size = box.getSize(new THREE.Vector3());

    state.baseCenter.copy(center);
    state.modelSize.copy(size);
    state.modelCenter.copy(center);

    var openMax = size.y * 0.16;
    state.openMaxWorld = openMax;

    var target = center.clone();
    target.y -= state.openValue * openMax * 0.5;

    camera.aspect = Math.max(0.2, stage.clientWidth / Math.max(1, stage.clientHeight));
    camera.updateProjectionMatrix();

    var fov = THREE.MathUtils.degToRad(camera.fov);
    var tanV = Math.tan(fov / 2);
    var tanH = tanV * camera.aspect;

    var elevation = THREE.MathUtils.degToRad(13);
    var camDir = new THREE.Vector3(0, Math.sin(elevation), Math.cos(elevation)).normalize();
    var right = new THREE.Vector3(1, 0, 0);
    var camUp = new THREE.Vector3().crossVectors(camDir, right).normalize();

    // Measure the real silhouette at full jaw opening, then fit it.
    state.openValue = 1;
    applyOpenAmount();
    root.updateMatrixWorld(true);

    var needed = measureFit(root, target, camDir, right, camUp, tanH, tanV);

    state.openValue = state.openTarget;
    applyOpenAmount();
    root.updateMatrixWorld(true);

    var dist = Math.max(needed * 1.035, 1);

    var homePos = target.clone().addScaledVector(camDir, dist);
    state.home = { pos: homePos, target: target.clone(), dist: dist };

    camera.position.copy(homePos);
    controls.target.copy(target);
    controls.minDistance = dist * 0.32;
    controls.maxDistance = dist * 3.2;
    controls.update();

    state.labelOffset = Math.max(32, Math.min(48, Math.min(stage.clientWidth, stage.clientHeight) * 0.045));

    applyOpenAmount();
    resize();
    updateRangeFill();

    state.ready = true;
    app.classList.add('ready');

    if (state.pendingFindings) setFindings(state.pendingFindings);

    // Showcase the interaction: start with the upper-right central incisor.
    if (!window.ODONTO_EMBED) {
      var firstTooth = state.byFdi.get(11);
      if (firstTooth) selectTooth(firstTooth);
    }

    if (window.parent && window.parent !== window) {
      window.parent.postMessage({ type: 'odonto:ready' }, window.location.origin);
    }

    loaderBar.style.width = '100%';
    setTimeout(function () { loaderEl.classList.add('done'); }, 220);
    setTimeout(function () {
      if (loaderEl.parentNode) loaderEl.parentNode.removeChild(loaderEl);
    }, 900);

    state.lastTime = performance.now();
    requestAnimationFrame(tick);
  }

  /* ---------------------------------------------------------------- *
   * Labels + leader lines
   * ---------------------------------------------------------------- */

  function createLabel(tooth) {
    var el = document.createElement('button');
    el.type = 'button';
    el.className = 'tooth-label';
    el.dataset.fdi = String(tooth.fdi);
    el.setAttribute('aria-label', tooth.fdi + ', ' + tooth.info.name);
    el.innerHTML = '<span>' + tooth.fdi + '</span>';

    el.addEventListener('click', function (e) {
      e.stopPropagation();
      selectTooth(tooth);
    });
    el.addEventListener('pointerenter', function (e) {
      if (e.pointerType === 'touch') return;
      setHovered(tooth);
    });
    el.addEventListener('pointerleave', function (e) {
      if (e.pointerType === 'touch') return;
      if (state.hovered === tooth) setHovered(null);
    });

    labelsLayer.appendChild(el);
    tooth.labelEl = el;

    var group = document.createElementNS(SVG_NS, 'g');
    var line = document.createElementNS(SVG_NS, 'line');
    line.setAttribute('class', 'leader-line');
    var dot = document.createElementNS(SVG_NS, 'circle');
    dot.setAttribute('class', 'leader-dot');
    dot.setAttribute('r', '1.7');

    group.appendChild(line);
    group.appendChild(dot);
    leaders.appendChild(group);

    tooth.leaderGroup = group;
    tooth.lineEl = line;
    tooth.dotEl = dot;
  }

  /* ---------------------------------------------------------------- *
   * Interaction
   * ---------------------------------------------------------------- */

  function jawVisible(tooth) {
    if (tooth.jaw === 'upper') return !!(state.upper && state.upper.visible);
    return !!(state.lower && state.lower.visible);
  }

  function setHovered(tooth) {
    if (state.hovered === tooth) return;
    state.hovered = tooth;
    renderer.domElement.style.cursor = tooth ? 'pointer' : 'grab';
  }

  function selectTooth(tooth) {
    var next = (tooth && tooth === state.selected) ? null : tooth;
    setSelectedTooth(next);
  }

  function setSelectedTooth(tooth) {
    var next = tooth || null;
    var prev = state.selected;

    if (prev && prev.labelEl) prev.labelEl.classList.remove('sel');
    state.selected = next;
    if (next && next.labelEl) next.labelEl.classList.add('sel');

    updateTooltipContent();

    if (state.onSelect) state.onSelect(next ? next.fdi : null);
    if (window.parent && window.parent !== window) {
      window.parent.postMessage(
        { type: 'odonto:selected', fdi: next ? next.fdi : null },
        window.location.origin
      );
    }
  }

  function selectFdi(fdi) {
    var n = (fdi === null || fdi === undefined || fdi === '') ? null : Number(fdi);
    var tooth = n ? (state.byFdi.get(n) || null) : null;
    if (tooth === state.selected) return;
    setSelectedTooth(tooth);
  }

  function activeTreatment(t) {
    return t.treatment || (state.braces[t.jaw] ? 'braces' : '');
  }

  function escHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function updateTooltipContent() {
    var t = state.hovered || state.selected;

    if (!t || !jawVisible(t)) {
      tooltip.classList.remove('show');
      return;
    }

    var tr = activeTreatment(t);
    var fs = t.findings || [];
    var cond = fs.filter(function (f) { return f.category === 'condition'; })[0] || null;
    var treat = fs.filter(function (f) { return f.category === 'treatment'; })[0] || null;
    var count = fs.length;
    var key = t.fdi + '|' + tr + '|' + (cond ? cond.code : '') + '|' + (treat ? treat.code : '') + '|' + count;

    if (tooltip.dataset.key !== key) {
      tooltip.dataset.key = key;
      var html =
        '<span class="tt-num">' + t.fdi + '</span>' +
        '<span class="tt-sep">·</span>' +
        '<span class="tt-name">' + t.info.name + '</span>';

      if (cond || treat) {
        if (cond) {
          html += '<span class="tt-treat" style="background:' +
            escHtml(cond.color || '#e5484d') + '">' + escHtml(cond.label) + '</span>';
        }
        if (treat) {
          html += '<span class="tt-treat" style="background:' +
            escHtml(treat.color || '#2f6fed') + '">' + escHtml(treat.label) + '</span>';
        }
      } else if (tr) {
        html += '<span class="tt-treat" style="background:' +
          TREATMENTS[tr].color + '">' + TREATMENTS[tr].name + '</span>';
      }

      html += '<span class="tt-chip">' + t.info.quadrantShort + '</span>';
      if (count) {
        html += '<span class="tt-count" title="Recorded entries">' + count + '</span>';
      }
      tooltip.innerHTML = html;
    }
  }

  /* ---------------------------------------------------------------- *
   * Treatments: procedural 3D overlays per tooth / jaw
   * ---------------------------------------------------------------- */

  var pickRay = new THREE.Raycaster();
  var Y_AXIS = new THREE.Vector3(0, 1, 0);
  var Z_AXIS = new THREE.Vector3(0, 0, 1);

  function jawNode(jaw) {
    return jaw === 'upper' ? state.upper : state.lower;
  }

  function archIndex(t) {
    var q = Math.floor(t.fdi / 10);
    var n = t.fdi % 10;
    return (q === 1 || q === 4) ? (8 - n) : (8 + n - 1);
  }

  function worldScaleOf(object) {
    return object.getWorldScale(new THREE.Vector3()).x || 1;
  }

  /* Point on the labial surface of a crown, found by raycasting inward. */
  function surfacePoint(t, dir) {
    var origin = t.worldCenter.clone().addScaledVector(dir, Math.max(0.3, t.radius * 1.6));
    pickRay.set(origin, dir.clone().negate());
    pickRay.far = Math.max(0.9, t.radius * 3.4);
    pickRay.near = 0;

    var hits = pickRay.intersectObject(t.mesh, false);
    if (hits.length) return hits[0].point.clone();
    return t.worldCenter.clone().addScaledVector(dir, t.radius * 0.42);
  }

  /* Orientation whose local +Z faces outwards and whose local +Y stays as
   * close to the tooth's long axis as possible (no arbitrary roll). */
  function surfaceQuat(dir) {
    var z = dir.clone().normalize();
    var x = new THREE.Vector3().crossVectors(Y_AXIS, z);
    if (x.lengthSq() < 1e-6) x.set(1, 0, 0);
    x.normalize();
    var y = new THREE.Vector3().crossVectors(z, x).normalize();
    return new THREE.Quaternion().setFromRotationMatrix(
      new THREE.Matrix4().makeBasis(x, y, z)
    );
  }

  /* ----- surface decals (fractured / veneer / sealant) -------------------
   * These three effects are flat 2D drawings printed onto the real crown
   * surface. The crown is measured from its OWN mesh only (the root, glow
   * shell and any other effects are children of the same object, so a plain
   * bounding box of the object would be too tall and shifted into the gum).
   * ----------------------------------------------------------------------- */

  var decalRay = new THREE.Raycaster();

  /* Crown vertices in world space (the crown mesh only, no children). */
  function crownWorldPoints(t) {
    t.mesh.updateWorldMatrix(true, false);
    var pos = t.mesh.geometry.attributes.position;
    var m = t.mesh.matrixWorld;
    var pts = new Array(pos.count);
    for (var i = 0; i < pos.count; i++) {
      pts[i] = new THREE.Vector3().fromBufferAttribute(pos, i).applyMatrix4(m);
    }
    return pts;
  }

  /* World-space frame for a crown. +Z is the average face normal seen from
   * `dirWorld` (labial by default, or straight up/down for the chewing
   * surface), +Y is the tooth's long axis projected onto that face, +X
   * completes the basis. `size` is the crown's true extent along each axis
   * and `center` its middle, so (u, v) in -1..1 spans the whole crown face. */
  function toothFrame(t, dirWorld) {
    var pts = crownWorldPoints(t);
    var outward = (dirWorld || t.outward).clone().normalize();
    var box = new THREE.Box3().setFromPoints(pts);
    var boxCenter = box.getCenter(new THREE.Vector3());

    // Average the surface normal over a few rays fired at the crown from
    // outside (a ray fired from inside would hit back faces and be culled).
    var side = new THREE.Vector3().crossVectors(Y_AXIS, outward);
    if (side.lengthSq() < 1e-6) side.set(1, 0, 0);
    side.normalize();
    var up = new THREE.Vector3().crossVectors(outward, side).normalize();
    var reach = Math.max(0.5, t.radius * 2.2);
    var spots = [[0, 0], [0.3, 0], [-0.3, 0], [0, 0.3], [0, -0.3]];
    var nSum = new THREE.Vector3();

    spots.forEach(function (s) {
      var origin = boxCenter.clone()
        .addScaledVector(side, s[0] * t.radius)
        .addScaledVector(up, s[1] * t.radius)
        .addScaledVector(outward, reach);
      decalRay.set(origin, outward.clone().negate());
      decalRay.near = 0;
      decalRay.far = reach * 2;
      var hits = decalRay.intersectObject(t.mesh, false);
      if (hits.length && hits[0].face) {
        var n = hits[0].face.normal.clone()
          .transformDirection(t.mesh.matrixWorld).normalize();
        if (n.dot(outward) > 0.1) nSum.add(n);
      }
    });

    var z = nSum.lengthSq() > 1e-6 ? nSum.normalize() : outward.clone();

    // Long axis: world up for a labial face; for a chewing surface use the
    // front-back direction so the frame doesn't spin with small tilts.
    var ref = Math.abs(outward.y) > 0.7 ? new THREE.Vector3(0, 0, 1) : Y_AXIS;
    var y = ref.clone().addScaledVector(z, -ref.dot(z));
    if (y.lengthSq() < 1e-4) y.set(1, 0, 0).addScaledVector(z, -z.x);
    y.normalize();
    var x = new THREE.Vector3().crossVectors(y, z).normalize();

    // True crown extent along the frame axes.
    var mn = [Infinity, Infinity, Infinity];
    var mx = [-Infinity, -Infinity, -Infinity];
    var d = new THREE.Vector3();
    pts.forEach(function (p) {
      d.subVectors(p, boxCenter);
      var a = d.dot(x), b = d.dot(y), c = d.dot(z);
      if (a < mn[0]) mn[0] = a; if (a > mx[0]) mx[0] = a;
      if (b < mn[1]) mn[1] = b; if (b > mx[1]) mx[1] = b;
      if (c < mn[2]) mn[2] = c; if (c > mx[2]) mx[2] = c;
    });

    var center = boxCenter.clone()
      .addScaledVector(x, (mn[0] + mx[0]) * 0.5)
      .addScaledVector(y, (mn[1] + mx[1]) * 0.5)
      .addScaledVector(z, (mn[2] + mx[2]) * 0.5);

    return {
      center: center,
      size: new THREE.Vector3(mx[0] - mn[0], mx[1] - mn[1], mx[2] - mn[2]),
      dir: z,
      xAxis: x,
      yAxis: y,
      zAxis: z
    };
  }

  /* Fire a ray at normalised (u, v) across the crown face, from outside
   * inwards. Returns { point, normal, dist } on the crown, plus `gumDist`
   * when a gum surface is in front of the crown at that spot. */
  function frameProbe(t, frame, u, v, crownOnly) {
    var start = frame.center.clone()
      .addScaledVector(frame.xAxis, u * frame.size.x * 0.5)
      .addScaledVector(frame.yAxis, v * frame.size.y * 0.5)
      .addScaledVector(frame.zAxis, frame.size.z * 0.5 + 0.25);

    decalRay.set(start, frame.zAxis.clone().negate());
    decalRay.near = 0;
    decalRay.far = frame.size.z + 0.6;

    var out = { point: null, normal: null, dist: Infinity, gumDist: Infinity };

    var hits = decalRay.intersectObject(t.mesh, false);
    if (hits.length) {
      out.point = hits[0].point.clone();
      out.dist = hits[0].distance;
      out.normal = hits[0].face
        ? hits[0].face.normal.clone().transformDirection(t.mesh.matrixWorld).normalize()
        : frame.zAxis.clone();
      if (out.normal.dot(frame.zAxis) < 0) out.normal.negate();
    }

    if (!crownOnly && state.gums && state.gums.length) {
      var gh = decalRay.intersectObjects(state.gums, false);
      if (gh.length) out.gumDist = gh[0].distance;
    }

    return out;
  }

  /* Vertical stretch (in frame v units, -1..1) of the labial face that is
   * actually on show: on the crown and not tucked under the gum. */
  function visibleSpan(t, frame) {
    var cols = [-0.5, 0, 0.5];
    var steps = 24;
    var upper = t.jaw === 'upper';
    var lo = -1;
    var hi = 1;

    cols.forEach(function (u) {
      var cMin = Infinity;
      var cMax = -Infinity;

      for (var i = 0; i <= steps; i++) {
        var v = -1 + 2 * (i / steps);
        var pr = frameProbe(t, frame, u, v);
        if (!pr.point) continue;
        if (pr.gumDist < pr.dist - 0.003) continue; // under the gum
        if (v < cMin) cMin = v;
        if (v > cMax) cMax = v;
      }

      if (cMin > cMax) return;

      // The gum line is the limit on every column; the biting edge is taken
      // from the centre column only, because pointed teeth (canines) are
      // much shorter at their sides.
      if (upper) {
        hi = Math.min(hi, cMax);
        if (u === 0) lo = cMin;
      } else {
        lo = Math.max(lo, cMin);
        if (u === 0) hi = cMax;
      }
    });

    if (hi - lo < 0.3) { lo = -0.7; hi = 0.7; }
    return { lo: lo, hi: hi };
  }

  /* Centre and half-height (v units) of a decal that fills the visible crown,
   * pulled back from the gum line and, optionally, from the biting edge. */
  function faceRegion(t, span, biteInset, gumInset) {
    var upper = t.jaw === 'upper';
    var lo = span.lo + (upper ? biteInset : gumInset);
    var hi = span.hi - (upper ? gumInset : biteInset);
    if (hi - lo < 0.2) { lo = span.lo; hi = span.hi; }
    return { vC: (lo + hi) * 0.5, vH: (hi - lo) * 0.5 };
  }

  /* Left/right edge (frame u units) of the crown face at height v, found with
   * a coarse scan and then refined by bisection so outlines come out smooth. */
  function crownRowExtent(t, frame, v) {
    var n = 24;
    var iL = -1;
    var iR = -1;
    var i;

    function hit(u) { return !!frameProbe(t, frame, u, v, true).point; }
    function uAt(k) { return -1 + 2 * (k / n); }

    for (i = 0; i <= n; i++) {
      if (hit(uAt(i))) {
        if (iL < 0) iL = i;
        iR = i;
      }
    }
    if (iL < 0) return null;

    function refine(inside, outside) {
      for (var k = 0; k < 7; k++) {
        var mid = (inside + outside) * 0.5;
        if (hit(mid)) inside = mid; else outside = mid;
      }
      return inside;
    }

    var l = iL > 0 ? refine(uAt(iL), uAt(iL - 1)) : uAt(iL);
    var r = iR < n ? refine(uAt(iR), uAt(iR + 1)) : uAt(iR);
    return { l: l, r: r };
  }

  /* Per-row centre / half-width so a decal follows the crown's own outline
   * (round incisors, pointed canines, wide molars) instead of a fixed box. */
  function outlineRows(t, frame, vC, vH, nv, fill) {
    var rows = [];
    var j;
    for (j = 0; j <= nv; j++) {
      var v = vC + ((j / nv) * 2 - 1) * vH;
      var e = crownRowExtent(t, frame, v);
      rows.push(e ? { uC: (e.l + e.r) * 0.5, uH: Math.max(0.04, (e.r - e.l) * 0.5) } : null);
    }

    // fill rows that missed the crown from their nearest neighbour
    for (j = 0; j <= nv; j++) {
      if (rows[j]) continue;
      for (var d = 1; d <= nv && !rows[j]; d++) {
        var a = rows[j - d];
        var b = rows[j + d];
        if (a) rows[j] = { uC: a.uC, uH: a.uH * 0.5 };
        else if (b) rows[j] = { uC: b.uC, uH: b.uH * 0.5 };
      }
      if (!rows[j]) rows[j] = { uC: 0, uH: 0.5 };
    }

    // smooth the outline (the low-poly crown has faceted edges)
    for (var pass = 0; pass < 2; pass++) {
      var prev = rows.map(function (r) { return { uC: r.uC, uH: r.uH }; });
      for (j = 1; j < nv; j++) {
        rows[j].uC = prev[j - 1].uC * 0.25 + prev[j].uC * 0.5 + prev[j + 1].uC * 0.25;
        rows[j].uH = prev[j - 1].uH * 0.25 + prev[j].uH * 0.5 + prev[j + 1].uH * 0.25;
      }
    }

    rows.forEach(function (r) { r.uH *= fill; });
    return rows;
  }

  /* Grid mesh that hugs the crown surface. Every grid point is a ray hit on
   * the real crown, nudged off it along the surface normal; cells that touch
   * a miss are dropped, so the decal can never overhang the crown outline.
   * Geometry is in the tooth mesh's local space (added as a child). */
  function buildSurfacePatch(t, frame, r) {
    var nu = r.nu;
    var nv = r.nv;
    var cols = nu + 1;
    var pos = [];
    var uvs = [];
    var ok = [];
    var i, j;

    t.mesh.updateWorldMatrix(true, false);

    for (j = 0; j <= nv; j++) {
      var k = (j / nv) * 2 - 1;
      var v = r.vC + k * r.vH;
      var width = 1 - (r.taper || 0) * k * k;
      var rowC = r.rows ? r.rows[j].uC : r.uC;
      var rowH = r.rows ? r.rows[j].uH : r.uH;

      for (i = 0; i <= nu; i++) {
        var s = (i / nu) * 2 - 1;
        var u = rowC + s * rowH * width;
        var pr = frameProbe(t, frame, u, v);
        var wp;

        if (pr.point) {
          var n = pr.normal.clone().multiplyScalar(0.5)
            .addScaledVector(frame.zAxis, 0.5).normalize();
          wp = pr.point.clone().addScaledVector(n, r.offset);
          ok.push(true);
        } else {
          wp = frame.center.clone()
            .addScaledVector(frame.xAxis, u * frame.size.x * 0.5)
            .addScaledVector(frame.yAxis, v * frame.size.y * 0.5);
          ok.push(false);
        }

        var lp = t.mesh.worldToLocal(wp);
        pos.push(lp.x, lp.y, lp.z);
        uvs.push((s + 1) * 0.5, r.flipV ? (1 - k) * 0.5 : (k + 1) * 0.5);
      }
    }

    var idx = [];
    for (j = 0; j < nv; j++) {
      for (i = 0; i < nu; i++) {
        var a = j * cols + i;
        var b = a + 1;
        var c = a + cols;
        var d = c + 1;
        if (!(ok[a] && ok[b] && ok[c] && ok[d])) continue;
        idx.push(a, b, c, b, d, c);
      }
    }

    var geo = new THREE.BufferGeometry();
    geo.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
    geo.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2));
    geo.setIndex(idx);
    geo.computeVertexNormals();
    return geo;
  }

  /* Draw a 2D image into a canvas texture for a flat surface decal. */
  function makeDecalTexture(size, draw) {
    var canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;
    var ctx = canvas.getContext('2d');
    draw(ctx, size);
    var tex = new THREE.CanvasTexture(canvas);
    tex.anisotropy = 4;
    tex.needsUpdate = true;
    return tex;
  }

  /* Flat, surface-hugging decal (no thickness): the 2D image is printed onto a
   * patch that follows the crown, so it reads as a marking rather than a mesh. */
  function makeSurfaceDecal(t, frame, region, texture, opts) {
    opts = opts || {};
    var geo = buildSurfacePatch(t, frame, {
      uC: region.uC || 0,
      uH: region.uH,
      vC: region.vC || 0,
      vH: region.vH,
      rows: region.rows || null,
      taper: opts.taper || 0,
      nu: opts.segmentsX != null ? opts.segmentsX : 26,
      nv: opts.segmentsY != null ? opts.segmentsY : 26,
      offset: opts.offset != null ? opts.offset : 0.004,
      flipV: !!opts.flipV
    });
    var mat = new THREE.MeshStandardMaterial({
      map: texture,
      color: opts.tint != null ? opts.tint : 0xffffff,
      metalness: 0,
      roughness: opts.roughness != null ? opts.roughness : 0.8,
      envMapIntensity: opts.env != null ? opts.env : 0.4,
      transparent: true,
      opacity: 0,
      depthWrite: false,
      side: THREE.DoubleSide,
      polygonOffset: true,
      polygonOffsetFactor: -4,
      polygonOffsetUnits: -4
    });
    var mesh = markNoPick(new THREE.Mesh(geo, mat));
    mesh.renderOrder = 7;
    t.mesh.add(mesh);
    return mesh;
  }

  function makeCrown(t) {
    var s = 1.07;
    var ws = worldScaleOf(t.mesh);
    var cover = new THREE.Mesh(
      t.mesh.geometry,
      new THREE.MeshStandardMaterial({
        color: 0xd7a33a,
        metalness: 0.88,
        roughness: 0.26,
        envMapIntensity: 1.0,
        polygonOffset: true,
        polygonOffsetFactor: -2,
        polygonOffsetUnits: -2
      })
    );

    var rest = t.centerLocal.clone().multiplyScalar(1 - s);

    var worldDir = new THREE.Vector3(0, t.jaw === 'upper' ? -1 : 1, 0);
    var qInv = t.mesh.getWorldQuaternion(new THREE.Quaternion()).invert();
    var localDir = worldDir.applyQuaternion(qInv).normalize();
    var slide = localDir.multiplyScalar(0.24 / ws);

    cover.scale.setScalar(s);
    cover.position.copy(rest).add(slide);
    cover.renderOrder = 6;
    cover.raycast = function () {};

    t.mesh.add(cover);
    t.fx.crown = cover;
    t.fx.crownT = 0;
    t.fx.crownRest = rest;
    t.fx.crownSlide = slide;
    t.shell.scale.setScalar(1.085);
  }

  function removeCrown(t) {
    if (!t.fx.crown) return;
    t.mesh.remove(t.fx.crown);
    t.fx.crown.material.dispose();
    t.fx.crown = null;
    t.fx.crownRest = null;
    t.fx.crownSlide = null;
    if (t.shell) t.shell.scale.setScalar(1.035);
  }

  function makeFilling(t) {
    var dir = t.outward.clone().normalize();
    var hit = surfacePoint(t, dir);
    var ws = worldScaleOf(t.mesh);
    var r = 0.055 / ws;

    var mesh = new THREE.Mesh(
      new THREE.SphereGeometry(r, 20, 14),
      new THREE.MeshStandardMaterial({
        color: 0x9aa3ad,
        metalness: 0.55,
        roughness: 0.4,
        envMapIntensity: 0.7
      })
    );

    var local = t.mesh.worldToLocal(hit.clone().addScaledVector(dir, 0.006));
    var qWorld = new THREE.Quaternion().setFromUnitVectors(Z_AXIS, dir);
    var qInv = t.mesh.getWorldQuaternion(new THREE.Quaternion()).invert();

    mesh.position.copy(local);
    mesh.quaternion.copy(qInv).multiply(qWorld);
    mesh.scale.setScalar(0.01);
    mesh.renderOrder = 6;
    mesh.raycast = function () {};
    t.mesh.add(mesh);

    t.fx.filling = mesh;
    t.fx.fillT = 0;
  }

  function removeFilling(t) {
    if (!t.fx.filling) return;
    t.mesh.remove(t.fx.filling);
    t.fx.filling.geometry.dispose();
    t.fx.filling.material.dispose();
    t.fx.filling = null;
  }

  function makeImplant(t) {
    var ws = worldScaleOf(t.mesh);
    var rootBox = t.root ? new THREE.Box3().setFromObject(t.root) : null;
    var rsize = rootBox ? rootBox.getSize(new THREE.Vector3()) : new THREE.Vector3(0.2, 0.28, 0.2);
    var rcenter = rootBox ? rootBox.getCenter(new THREE.Vector3()) : t.worldCenter.clone();

    var height = Math.max(0.14, rsize.y * 0.72) / ws;
    var rad = Math.max(0.018, Math.min(rsize.x, rsize.z) * 0.105) / ws;

    var group = new THREE.Group();
    var metal = new THREE.MeshStandardMaterial({
      color: 0xc7d0d8,
      metalness: 0.95,
      roughness: 0.3,
      envMapIntensity: 0.9
    });

    // Screw post, narrower towards the apex so it stays inside the root.
    var post = new THREE.Mesh(
      new THREE.CylinderGeometry(rad * 0.55, rad, height, 18, 1),
      metal
    );
    post.raycast = function () {};
    group.add(post);

    var ringGeo = new THREE.TorusGeometry(rad * 0.94, rad * 0.13, 6, 16);
    for (var i = 0; i < 5; i++) {
      var ring = new THREE.Mesh(ringGeo, metal);
      ring.rotation.x = Math.PI / 2;
      ring.position.y = -height / 2 + height * (0.16 + i * 0.155);
      ring.raycast = function () {};
      group.add(ring);
    }

    var collar = new THREE.Mesh(
      new THREE.TorusGeometry(rad * 1.7, rad * 0.26, 8, 24),
      metal
    );
    collar.rotation.x = Math.PI / 2;
    collar.position.y = -height / 2 + rad * 0.18;
    collar.raycast = function () {};
    group.add(collar);

    var axisWorld = new THREE.Vector3(0, t.jaw === 'upper' ? 1 : -1, 0);
    var qInv = t.mesh.getWorldQuaternion(new THREE.Quaternion()).invert();
    var axisLocal = axisWorld.clone().applyQuaternion(qInv).normalize();

    // Nudge the screw towards the gum so its tip never breaks the apex.
    rcenter.addScaledVector(axisWorld, -0.12 * height * ws);

    group.quaternion.setFromUnitVectors(Y_AXIS, axisLocal);
    group.position.copy(t.mesh.worldToLocal(rcenter.clone()));
    group.scale.set(1, 0.01, 1);

    t.mesh.add(group);
    t.fx.implant = group;
    t.fx.implantT = 0;
  }

  function removeImplant(t) {
    if (!t.fx.implant) return;
    t.mesh.remove(t.fx.implant);
    t.fx.implant.traverse(function (o) {
      if (o.geometry) o.geometry.dispose();
      if (o.material) o.material.dispose();
    });
    t.fx.implant = null;
  }

  function isToothHidden(t) {
    return t.treatment === 'extraction' || t.treatment === 'missing';
  }

  function braceAllowed(t) {
    return !isToothHidden(t) &&
      t.treatment !== 'impacted' &&
      t.treatment !== 'unerupted';
  }

  function hideBracket(t) {
    var bracket = state.braceBrackets[t.jaw].get(t.fdi);
    if (bracket) bracket.visible = false;
  }

  /* ----- shared helpers for the procedural overlays ----- */

  var noPick = function () {};

  function fxMaterial(color, opts) {
    opts = opts || {};
    var mat = new THREE.MeshStandardMaterial({
      color: color,
      metalness: opts.metalness != null ? opts.metalness : 0.08,
      roughness: opts.roughness != null ? opts.roughness : 0.6,
      envMapIntensity: opts.envMapIntensity != null ? opts.envMapIntensity : 0.6,
      transparent: !!opts.transparent,
      opacity: opts.opacity != null ? opts.opacity : 1,
      side: opts.side != null ? opts.side : THREE.FrontSide,
      depthWrite: opts.depthWrite != null ? opts.depthWrite : true
    });
    if (opts.emissive != null) {
      mat.emissive = new THREE.Color(opts.emissive);
      mat.emissiveIntensity = opts.emissiveIntensity != null ? opts.emissiveIntensity : 0.2;
    }
    return mat;
  }

  function markNoPick(obj) {
    obj.raycast = noPick;
    return obj;
  }

  function disposeTree(obj) {
    obj.traverse(function (child) {
      if (child.geometry && !child.userData.sharedGeometry) child.geometry.dispose();
      if (child.material) {
        if (Array.isArray(child.material)) {
          child.material.forEach(function (m) {
            if (!m) return;
            if (m.map) m.map.dispose();
            m.dispose();
          });
        } else {
          if (child.material.map) child.material.map.dispose();
          child.material.dispose();
        }
      }
    });
  }

  function dropFx(t, key) {
    var obj = t.fx[key];
    if (!obj) return;
    if (obj.parent) obj.parent.remove(obj);
    disposeTree(obj);
    t.fx[key] = null;
  }

  function restoreTooth(t) {
    var o = t.transformOrig;
    if (!o) return;
    t.mesh.position.copy(o.position);
    t.mesh.quaternion.copy(o.quaternion);
    t.mesh.scale.copy(o.scale);
    t.mesh.visible = o.visible;
    t.mesh.material.opacity = o.opacity;
    t.mesh.material.transparent = o.transparent;
    t.mesh.material.needsUpdate = true;
    t.fx.xform = null;
    t.fx.mob = null;
  }

  /* Position the mesh so its centre lands at the current world centre plus
   * `worldOffset`, given a target local rotation. Rotating a tooth around
   * its own origin would swing it out of the arch, so we re-anchor the centre. */
  function targetPositionFor(t, targetQuat, worldOffset) {
    var parent = t.mesh.parent;
    var cWorld = t.centerLocal.clone().applyMatrix4(t.mesh.matrixWorld);
    cWorld.add(worldOffset);
    var desiredLocal = cWorld.applyMatrix4(
      new THREE.Matrix4().copy(parent.matrixWorld).invert()
    );
    var rotatedCentre = t.centerLocal.clone()
      .multiply(t.mesh.scale)
      .applyQuaternion(targetQuat);
    return desiredLocal.sub(rotatedCentre);
  }

  /* ----- gum-margin marker shared by socket / missing / mobility ----- */

  function makeGumMarker(t, opts) {
    opts = opts || {};
    var jaw = jawNode(t.jaw);
    if (!jaw) return null;

    jaw.updateMatrixWorld(true);
    var ws = worldScaleOf(jaw);
    var worldPos = t.centerLocal.clone().applyMatrix4(t.mesh.matrixWorld);
    // Sit on the gum margin — just cervical of the crown centre.
    worldPos.y += t.jaw === 'upper' ? -0.1 : 0.1;

    var radius = (opts.radius || 0.088) / ws;
    var discMat = new THREE.MeshBasicMaterial({
      color: opts.disc != null ? opts.disc : 0x5e1414,
      transparent: true,
      opacity: 0,
      depthWrite: false,
      side: THREE.DoubleSide
    });
    var ringMat = new THREE.MeshStandardMaterial({
      color: opts.ring != null ? opts.ring : 0x7a2020,
      emissive: opts.emissive != null ? opts.emissive : 0x1e0505,
      emissiveIntensity: 0.32,
      metalness: 0.18,
      roughness: 0.75,
      envMapIntensity: 0.35,
      transparent: true,
      opacity: 0
    });

    var group = new THREE.Group();
    var disc = markNoPick(new THREE.Mesh(new THREE.CircleGeometry(radius, 30), discMat));
    var ring = markNoPick(new THREE.Mesh(
      new THREE.TorusGeometry(radius, radius * 0.09, 8, 32),
      ringMat
    ));
    group.add(disc);
    group.add(ring);

    var outwardWorld = t.outward.clone().normalize();
    var qWorld = new THREE.Quaternion().setFromUnitVectors(Z_AXIS, outwardWorld);
    var qInv = jaw.getWorldQuaternion(new THREE.Quaternion()).invert();

    group.position.copy(jaw.worldToLocal(worldPos.clone()));
    group.quaternion.copy(qInv).multiply(qWorld);
    group.scale.setScalar(0.2);
    group.userData = {
      discMat: discMat,
      ringMat: ringMat,
      discOpacity: opts.discOpacity != null ? opts.discOpacity : 0.82,
      ringOpacity: opts.ringOpacity != null ? opts.ringOpacity : 0.95
    };
    jaw.add(group);

    t.fx.marker = group;
    t.fx.markerT = 0;
    return group;
  }

  function removeMarker(t) {
    if (!t.fx.marker) return;
    if (t.fx.marker.parent) t.fx.marker.parent.remove(t.fx.marker);
    t.fx.marker.traverse(function (o) {
      if (o.geometry) o.geometry.dispose();
      if (o.material) o.material.dispose();
    });
    t.fx.marker = null;
  }

  /* Wireframe ghost of a tooth, left at its original place. */
  function makeGhost(t, color) {
    var parent = t.mesh.parent;
    if (!parent) return null;
    var ghost = new THREE.Mesh(
      t.mesh.geometry,
      new THREE.MeshBasicMaterial({
        color: color,
        wireframe: true,
        transparent: true,
        opacity: 0.34,
        depthWrite: false
      })
    );
    ghost.userData.sharedGeometry = true;
    ghost.position.copy(t.mesh.position);
    ghost.quaternion.copy(t.mesh.quaternion);
    ghost.scale.copy(t.mesh.scale);
    ghost.renderOrder = 3;
    markNoPick(ghost);
    parent.add(ghost);
    t.fx.ghost = ghost;
    return ghost;
  }

  function removeGhost(t) {
    if (!t.fx.ghost) return;
    if (t.fx.ghost.parent) t.fx.ghost.parent.remove(t.fx.ghost);
    t.fx.ghost.material.dispose();
    t.fx.ghost = null;
  }

  /* ----- caries / decay ----- */

  function makeCaries(t) {
    var group = new THREE.Group();
    var mat = fxMaterial(0x3d1a12, {
      roughness: 0.95,
      metalness: 0.02,
      emissive: 0x1a0503,
      emissiveIntensity: 0.45
    });
    var ws = worldScaleOf(t.mesh);
    var qInv = t.mesh.getWorldQuaternion(new THREE.Quaternion()).invert();
    var baseR = t.radius / ws;
    var spots = [
      { turn: 0, lift: 0, r: 0.19, flat: 0.42 },
      { turn: 0.55, lift: 0.3, r: 0.09, flat: 0.32 },
      { turn: -0.44, lift: -0.34, r: 0.07, flat: 0.32 }
    ];

    spots.forEach(function (s) {
      var dir = t.outward.clone().normalize();
      dir.applyAxisAngle(Y_AXIS, s.turn * 0.28);
      var side = new THREE.Vector3().crossVectors(Y_AXIS, dir).normalize();
      dir.addScaledVector(side, s.lift * 0.2).normalize();

      var hit = surfacePoint(t, dir);
      var local = t.mesh.worldToLocal(hit.clone().addScaledVector(dir, 0.004));
      var qWorld = new THREE.Quaternion().setFromUnitVectors(Z_AXIS, dir);

      var spot = markNoPick(new THREE.Mesh(
        new THREE.SphereGeometry(baseR * s.r, 18, 12),
        mat
      ));
      spot.position.copy(local);
      spot.quaternion.copy(qInv).multiply(qWorld);
      spot.scale.set(1, 1, s.flat);
      spot.renderOrder = 6;
      group.add(spot);
    });

    group.scale.setScalar(0.15);
    markNoPick(group);
    t.mesh.add(group);
    t.fx.caries = group;
    t.fx.cariesT = 0;
  }

  /* ----- fractured tooth: a crack running in from the biting edge ----- */

  function drawFractureCanvas(ctx, S) {
    ctx.clearRect(0, 0, S, S);
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';

    // Drawn for an upper tooth: the biting edge is the bottom of the image.
    // Lower teeth flip the image so the crack still starts at their edge.
    var cracks = [
      { w: 1.0, pts: [[0.02, -1.0], [-0.12, -0.74], [0.08, -0.52], [-0.07, -0.28], [0.10, -0.06], [-0.02, 0.18], [0.07, 0.40]] },
      { w: 0.72, pts: [[0.08, -0.52], [0.34, -0.42], [0.50, -0.24]] },
      { w: 0.7, pts: [[-0.07, -0.28], [-0.34, -0.20], [-0.48, 0.00]] },
      { w: 0.55, pts: [[0.10, -0.06], [0.30, 0.08]] }
    ];

    function toX(u) { return (u + 1) * 0.5 * S; }
    function toY(v) { return (1 - v) * 0.5 * S; }
    function trace(pts, dx, dy) {
      ctx.beginPath();
      ctx.moveTo(toX(pts[0][0]) + dx, toY(pts[0][1]) + dy);
      for (var i = 1; i < pts.length; i++) {
        ctx.lineTo(toX(pts[i][0]) + dx, toY(pts[i][1]) + dy);
      }
    }

    // soft warm halo so the crack reads from a distance (matches the orange tag)
    cracks.forEach(function (c) {
      trace(c.pts, 0, 0);
      ctx.strokeStyle = 'rgba(240, 140, 46, 0.28)';
      ctx.lineWidth = S * 0.085 * c.w;
      ctx.stroke();
    });

    // dark crack
    cracks.forEach(function (c) {
      trace(c.pts, 0, 0);
      ctx.strokeStyle = 'rgba(20, 10, 4, 1)';
      ctx.lineWidth = S * 0.04 * c.w;
      ctx.stroke();
    });

    // thin lit edge on one side, like light catching the fracture
    cracks.forEach(function (c) {
      trace(c.pts, S * 0.007, -S * 0.004);
      ctx.strokeStyle = 'rgba(255, 255, 255, 0.35)';
      ctx.lineWidth = S * 0.006;
      ctx.stroke();
    });
  }

  function makeFracture(t) {
    var frame = toothFrame(t);
    var span = visibleSpan(t, frame);
    var reg = faceRegion(t, span, 0.02, 0.12);
    var tex = makeDecalTexture(256, drawFractureCanvas);
    // keep the drawing's proportions: a wide molar face would squash it flat
    var halfH = reg.vH * frame.size.y * 0.5;
    var uH = Math.max(0.25, Math.min(0.8, (halfH * 0.95) / (frame.size.x * 0.5)));
    var mesh = makeSurfaceDecal(t, frame, { uH: uH, vC: reg.vC, vH: reg.vH }, tex, {
      roughness: 0.9,
      taper: 0.06,
      offset: 0.0035,
      flipV: t.jaw === 'lower'
    });

    t.fx.fracture = mesh;
    t.fx.fractureT = 0;
  }

  /* ----- veneer: a porcelain shell over the visible labial face ----- */

  function drawVeneerCanvas(ctx, S) {
    ctx.clearRect(0, 0, S, S);
    var pad = S * 0.04;
    var w = S - pad * 2;
    var h = S - pad * 2;
    var r = S * 0.17;

    function shape(inset) {
      var p = pad + (inset || 0);
      var ww = w - (inset || 0) * 2;
      var hh = h - (inset || 0) * 2;
      var rr = Math.max(2, r - (inset || 0) * 0.6);
      ctx.beginPath();
      ctx.moveTo(p + rr, p);
      ctx.lineTo(p + ww - rr, p);
      ctx.quadraticCurveTo(p + ww, p, p + ww, p + rr);
      ctx.lineTo(p + ww, p + hh - rr);
      ctx.quadraticCurveTo(p + ww, p + hh, p + ww - rr, p + hh);
      ctx.lineTo(p + rr, p + hh);
      ctx.quadraticCurveTo(p, p + hh, p, p + hh - rr);
      ctx.lineTo(p, p + rr);
      ctx.quadraticCurveTo(p, p, p + rr, p);
      ctx.closePath();
    }

    // pale aqua porcelain so the shell stands out against the cream enamel
    var grad = ctx.createLinearGradient(0, pad, 0, pad + h);
    grad.addColorStop(0, '#e9fcf9');
    grad.addColorStop(0.5, '#b4ece4');
    grad.addColorStop(1, '#6fd6c9');
    shape(0);
    ctx.fillStyle = grad;
    ctx.fill();

    // diagonal gloss
    var sheen = ctx.createLinearGradient(pad, pad, pad + w * 0.8, pad + h * 0.8);
    sheen.addColorStop(0, 'rgba(255,255,255,0.85)');
    sheen.addColorStop(0.4, 'rgba(255,255,255,0.10)');
    sheen.addColorStop(1, 'rgba(255,255,255,0)');
    shape(0);
    ctx.fillStyle = sheen;
    ctx.fill();

    // crisp teal outline plus a faint inner rim
    shape(0);
    ctx.strokeStyle = 'rgba(6, 105, 96, 1)';
    ctx.lineWidth = S * 0.042;
    ctx.stroke();

    shape(S * 0.045);
    ctx.strokeStyle = 'rgba(255, 255, 255, 0.7)';
    ctx.lineWidth = S * 0.011;
    ctx.stroke();
  }

  function makeVeneer(t) {
    var frame = toothFrame(t);
    var span = visibleSpan(t, frame);
    var reg = faceRegion(t, span, 0.06, 0.12);
    var tex = makeDecalTexture(256, drawVeneerCanvas);
    var rows = outlineRows(t, frame, reg.vC, reg.vH, 26, 0.88);
    var mesh = makeSurfaceDecal(t, frame, { uH: 0.84, vC: reg.vC, vH: reg.vH, rows: rows }, tex, {
      roughness: 0.3,
      taper: 0,
      offset: 0.0045
    });

    t.fx.veneer = mesh;
    t.fx.veneerT = 0;
  }

  /* ----- sealant: teal film sealing the grooves of the chewing surface ----- */

  function drawSealantCanvas(ctx, S) {
    ctx.clearRect(0, 0, S, S);
    var cx = S * 0.5;
    var cy = S * 0.5;
    var rx = S * 0.44;
    var ry = S * 0.42;

    function blob() {
      ctx.beginPath();
      ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
    }

    var g = ctx.createRadialGradient(
      cx - rx * 0.25, cy - ry * 0.3, S * 0.02,
      cx, cy, rx
    );
    g.addColorStop(0, '#3fd1bd');
    g.addColorStop(0.55, '#14a89a');
    g.addColorStop(0.9, '#0b857a');
    g.addColorStop(1, '#0a6e66');
    blob();
    ctx.fillStyle = g;
    ctx.fill();

    // sealed fissures: a central groove with a few branches
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.strokeStyle = 'rgba(4, 70, 64, 0.7)';
    ctx.lineWidth = S * 0.026;
    ctx.beginPath();
    ctx.moveTo(cx - rx * 0.62, cy);
    ctx.lineTo(cx + rx * 0.62, cy);
    ctx.moveTo(cx, cy - ry * 0.6);
    ctx.lineTo(cx, cy + ry * 0.6);
    ctx.moveTo(cx - rx * 0.38, cy - ry * 0.38);
    ctx.lineTo(cx + rx * 0.38, cy + ry * 0.38);
    ctx.stroke();

    blob();
    ctx.strokeStyle = 'rgba(15, 118, 110, 0.95)';
    ctx.lineWidth = S * 0.026;
    ctx.stroke();

    ctx.beginPath();
    ctx.ellipse(
      cx - rx * 0.32, cy - ry * 0.36,
      rx * 0.3, ry * 0.16, -0.5, 0, Math.PI * 2
    );
    ctx.fillStyle = 'rgba(255, 255, 255, 0.55)';
    ctx.fill();
  }

  function makeSealant(t) {
    var occDir = new THREE.Vector3(0, t.jaw === 'upper' ? -1 : 1, 0);
    var frame = toothFrame(t, occDir);
    var tex = makeDecalTexture(256, drawSealantCanvas);
    var mesh = makeSurfaceDecal(t, frame, { uH: 0.72, vH: 0.72 }, tex, {
      roughness: 0.55,
      taper: 0,
      offset: 0.0045,
      tint: 0xd2d2d2,
      env: 0.2
    });

    t.fx.sealant = mesh;
    t.fx.sealantT = 0;
  }

  /* ----- root canal: gutta-percha canals inside a ghosted root ----- */

  function makeRootCanal(t) {
    var jaw = jawNode(t.jaw);
    if (!jaw) return;

    state.root.updateMatrixWorld(true);
    jaw.updateMatrixWorld(true);
    t.mesh.updateMatrixWorld(true);

    var group = new THREE.Group();
    var invJaw = new THREE.Matrix4().copy(jaw.matrixWorld).invert();
    var ws = worldScaleOf(jaw);
    var rootBox = t.root ? new THREE.Box3().setFromObject(t.root) : null;
    var rsize = rootBox
      ? rootBox.getSize(new THREE.Vector3())
      : new THREE.Vector3(0.2, 0.3, 0.2);
    var rcenter = rootBox ? rootBox.getCenter(new THREE.Vector3()) : t.worldCenter.clone();

    if (t.root) {
      var rootMat = fxMaterial(0xff4d4d, {
        metalness: 0.05,
        roughness: 0.55,
        envMapIntensity: 0.5,
        transparent: true,
        opacity: 0,
        side: THREE.DoubleSide,
        depthWrite: false,
        emissive: 0x7a0000,
        emissiveIntensity: 0.45
      });
      rootMat.depthTest = false;
      var shell = markNoPick(new THREE.Mesh(t.root.geometry, rootMat));
      shell.userData.sharedGeometry = true;
      shell.matrixAutoUpdate = false;
      shell.matrix.copy(invJaw).multiply(t.root.matrixWorld);
      shell.renderOrder = 8;
      group.add(shell);
      group.userData.rootMat = rootMat;
    }

    var canalMat = fxMaterial(0xff2d2d, {
      metalness: 0.15,
      roughness: 0.45,
      envMapIntensity: 0.6,
      transparent: true,
      opacity: 0,
      emissive: 0x8a0000,
      emissiveIntensity: 0.6
    });
    canalMat.depthTest = false;
    var canalDir = new THREE.Vector3(0, t.jaw === 'upper' ? 1 : -1, 0);
    var canalLenWorld = Math.max(0.12, rsize.y * 0.82);
    var canalRadWorld = Math.max(0.007, Math.min(rsize.x, rsize.z) * 0.11);
    var nCanals = t.info.type >= 6 ? 2 : 1;
    var side = new THREE.Vector3().crossVectors(Y_AXIS, t.outward).normalize();
    var qJawInv = jaw.getWorldQuaternion(new THREE.Quaternion()).invert();
    var canalQuat = qJawInv.multiply(
      new THREE.Quaternion().setFromUnitVectors(Y_AXIS, canalDir)
    );

    for (var i = 0; i < nCanals; i++) {
      var off = (i - (nCanals - 1) / 2) * canalRadWorld * 2.4;
      var worldPos = rcenter.clone().addScaledVector(side, off);
      var canal = markNoPick(new THREE.Mesh(
        new THREE.CylinderGeometry(
          canalRadWorld * 0.45 / ws,
          canalRadWorld / ws,
          canalLenWorld / ws,
          10, 1
        ),
        canalMat
      ));
      canal.position.copy(jaw.worldToLocal(worldPos.clone()));
      canal.quaternion.copy(canalQuat);
      canal.renderOrder = 9;
      group.add(canal);
    }

    // Access cavity on the occlusal surface.
    var occWorld = new THREE.Vector3(0, t.jaw === 'upper' ? -1 : 1, 0);
    var hit = surfacePoint(t, occWorld);
    var qWorld = new THREE.Quaternion().setFromUnitVectors(Z_AXIS, occWorld);
    var qInv = t.mesh.getWorldQuaternion(new THREE.Quaternion()).invert();
    var accessMat = fxMaterial(0x3a1414, {
      roughness: 0.85,
      metalness: 0.05,
      emissive: 0x1a0505,
      emissiveIntensity: 0.35,
      transparent: true,
      opacity: 0
    });
    var access = markNoPick(new THREE.Mesh(
      new THREE.CircleGeometry(Math.max(0.012, t.radius / worldScaleOf(t.mesh) * 0.18), 24),
      accessMat
    ));
    access.position.copy(t.mesh.worldToLocal(hit.clone().addScaledVector(occWorld, 0.006)));
    access.quaternion.copy(qInv).multiply(qWorld);
    access.renderOrder = 7;
    t.mesh.add(access);
    t.fx.rcAccess = access;

    jaw.add(group);
    t.fx.rootcanal = group;
    t.fx.rcT = 0;
    t.fx.rcMats = {
      rootMat: group.userData.rootMat || null,
      canalMat: canalMat,
      accessMat: accessMat
    };
  }

  function removeRootCanal(t) {
    if (t.fx.rootcanal) {
      if (t.fx.rootcanal.parent) t.fx.rootcanal.parent.remove(t.fx.rootcanal);
      disposeTree(t.fx.rootcanal);
      t.fx.rootcanal = null;
    }
    if (t.fx.rcAccess) {
      if (t.fx.rcAccess.parent) t.fx.rcAccess.parent.remove(t.fx.rcAccess);
      t.fx.rcAccess.geometry.dispose();
      t.fx.rcAccess.material.dispose();
      t.fx.rcAccess = null;
    }
    t.fx.rcMats = null;
  }

  /* ----- bridge: three connected porcelain caps across the arch ----- */

  function makeBridge(t) {
    var jaw = jawNode(t.jaw);
    if (!jaw) return;

    state.root.updateMatrixWorld(true);
    jaw.updateMatrixWorld(true);

    var list = state.teeth.filter(function (x) {
      return x.jaw === t.jaw;
    }).sort(function (a, b) { return archIndex(a) - archIndex(b); });
    var idx = list.indexOf(t);
    var units = [];
    [idx - 1, idx, idx + 1].forEach(function (i) {
      if (i >= 0 && i < list.length && units.indexOf(list[i]) < 0) units.push(list[i]);
    });

    var group = new THREE.Group();
    group.name = 'Bridge_' + t.fdi;

    var ceramic = fxMaterial(0xefe4cf, {
      metalness: 0.12,
      roughness: 0.3,
      envMapIntensity: 1.0,
      transparent: true,
      opacity: 0,
      emissive: 0x6a4a18,
      emissiveIntensity: 0.08
    });
    var gold = fxMaterial(0xc9a25a, {
      metalness: 0.72,
      roughness: 0.32,
      envMapIntensity: 0.9,
      transparent: true,
      opacity: 0
    });

    var invJaw = new THREE.Matrix4().copy(jaw.matrixWorld).invert();
    var centers = [];

    units.forEach(function (u) {
      u.mesh.updateMatrixWorld(true);
      var m = new THREE.Matrix4().copy(invJaw).multiply(u.mesh.matrixWorld);
      var c = u.centerLocal;
      var s = 1.045;
      m.multiply(new THREE.Matrix4().makeTranslation(c.x, c.y, c.z));
      m.multiply(new THREE.Matrix4().makeScale(s, s, s));
      m.multiply(new THREE.Matrix4().makeTranslation(-c.x, -c.y, -c.z));

      var cap = markNoPick(new THREE.Mesh(u.mesh.geometry, ceramic));
      cap.userData.sharedGeometry = true;
      cap.matrixAutoUpdate = false;
      cap.matrix.copy(m);
      cap.renderOrder = 6;
      group.add(cap);

      var wc = u.centerLocal.clone().applyMatrix4(u.mesh.matrixWorld);
      centers.push(jaw.worldToLocal(wc.clone()));
    });

    var ws = worldScaleOf(jaw);
    for (var i = 0; i < centers.length - 1; i++) {
      var a = centers[i];
      var b = centers[i + 1];
      var dir = b.clone().sub(a);
      var len = dir.length();
      if (len < 1e-4) continue;
      var bar = markNoPick(new THREE.Mesh(
        new THREE.CylinderGeometry(0.022 / ws, 0.022 / ws, len, 10),
        gold
      ));
      bar.position.copy(a).add(b).multiplyScalar(0.5);
      bar.quaternion.setFromUnitVectors(Y_AXIS, dir.normalize());
      bar.renderOrder = 6;
      group.add(bar);
    }

    jaw.add(group);
    t.fx.bridge = group;
    t.fx.bridgeT = 0;
    t.fx.bridgeMats = [ceramic, gold];
  }

  /* ----- condition-specific tooth transforms ----- */

  function makeMissing(t) {
    makeGhost(t, 0x8b95a5);
    t.mesh.visible = false;
    hideBracket(t);
    makeGumMarker(t, {
      disc: 0x4b5563,
      ring: 0x6b7280,
      emissive: 0x111827,
      discOpacity: 0.45,
      ringOpacity: 0.85,
      radius: 0.082
    });
  }

  function makeImpacted(t) {
    var parent = t.mesh.parent;
    parent.updateMatrixWorld(true);
    t.mesh.updateMatrixWorld(true);

    var qParentInv = parent.getWorldQuaternion(new THREE.Quaternion()).invert();
    var qWorld = t.mesh.getWorldQuaternion(new THREE.Quaternion());
    var qDelta = new THREE.Quaternion().setFromAxisAngle(
      t.outward.clone().normalize(),
      THREE.MathUtils.degToRad(26)
    );
    var qTarget = qParentInv.clone().multiply(qDelta.multiply(qWorld));

    var box = new THREE.Box3().setFromObject(t.mesh);
    var h = box.getSize(new THREE.Vector3()).y || 0.2;
    var gumDir = new THREE.Vector3(0, t.jaw === 'upper' ? 1 : -1, 0);
    var pTarget = targetPositionFor(t, qTarget, gumDir.multiplyScalar(h * 0.12));

    t.fx.xform = {
      p0: t.mesh.position.clone(),
      q0: t.mesh.quaternion.clone(),
      p1: pTarget,
      q1: qTarget,
      t: 0,
      dur: 0.7
    };

    hideBracket(t);

    makeGumMarker(t, {
      disc: 0x8b5cf6,
      ring: 0x8b5cf6,
      emissive: 0x3b1d75,
      discOpacity: 0.25,
      ringOpacity: 0.9,
      radius: 0.095
    });
  }

  function makeUnerupted(t) {
    makeGhost(t, 0x9ca3af);

    t.mesh.material.transparent = true;
    t.mesh.material.opacity = 0.62;
    t.mesh.material.needsUpdate = true;

    var box = new THREE.Box3().setFromObject(t.mesh);
    var h = box.getSize(new THREE.Vector3()).y || 0.2;
    var gumDir = new THREE.Vector3(0, t.jaw === 'upper' ? 1 : -1, 0);
    var qTarget = t.mesh.quaternion.clone();
    var pTarget = targetPositionFor(t, qTarget, gumDir.multiplyScalar(h * 0.45));

    t.fx.xform = {
      p0: t.mesh.position.clone(),
      q0: t.mesh.quaternion.clone(),
      p1: pTarget,
      q1: qTarget,
      t: 0,
      dur: 0.8
    };

    hideBracket(t);

    makeGumMarker(t, {
      disc: 0x9ca3af,
      ring: 0x9ca3af,
      emissive: 0x374151,
      discOpacity: 0.18,
      ringOpacity: 0.75,
      radius: 0.09
    });
  }

  function makeMobility(t) {
    var parent = t.mesh.parent;
    parent.updateMatrixWorld(true);

    var qParentInv = parent.getWorldQuaternion(new THREE.Quaternion()).invert();
    var axis = t.outward.clone().normalize().applyQuaternion(qParentInv).normalize();
    var side = new THREE.Vector3().crossVectors(Y_AXIS, t.outward).normalize()
      .applyQuaternion(qParentInv).normalize();

    t.fx.mob = {
      axis: axis,
      side: side,
      phase: Math.random() * Math.PI * 2
    };

    makeGumMarker(t, {
      disc: 0xeab308,
      ring: 0xeab308,
      emissive: 0x6b4e00,
      discOpacity: 0.16,
      ringOpacity: 0.9,
      radius: 0.095
    });
  }

  function makeExtraction(t) {
    t.mesh.material.transparent = true;
    t.mesh.material.needsUpdate = true;
    t.fx.extractT = 0.0001;

    makeGumMarker(t, {
      disc: 0x5e1414,
      ring: 0x7a2020,
      emissive: 0x1e0505,
      discOpacity: 0.82,
      ringOpacity: 0.95,
      radius: 0.088
    });

    hideBracket(t);
  }

  function setTreatment(t, type) {
    if (!t) return;

    clearTreatment(t);
    t.treatment = type || null;

    if (type === 'crown') {
      makeCrown(t);
    } else if (type === 'filling') {
      makeFilling(t);
    } else if (type === 'implant') {
      makeImplant(t);
    } else if (type === 'extraction') {
      makeExtraction(t);
    } else if (type === 'missing') {
      makeMissing(t);
    } else if (type === 'caries') {
      makeCaries(t);
    } else if (type === 'fractured') {
      makeFracture(t);
    } else if (type === 'impacted') {
      makeImpacted(t);
    } else if (type === 'mobility') {
      makeMobility(t);
    } else if (type === 'unerupted') {
      makeUnerupted(t);
    } else if (type === 'bridge') {
      makeBridge(t);
    } else if (type === 'rootcanal') {
      makeRootCanal(t);
    } else if (type === 'sealant') {
      makeSealant(t);
    } else if (type === 'veneer') {
      makeVeneer(t);
    } else if (type === 'babytooth') {
      // No geometry — just tint the crown pink.
      t.fx.colorTo = new THREE.Color(0xff1493);
      t.fx.envTo = 0.1;
    }

    updateTooltipContent();
  }

  function clearTreatment(t) {
    if (!t) return;

    removeCrown(t);
    removeFilling(t);
    removeImplant(t);
    removeMarker(t);
    removeGhost(t);
    dropFx(t, 'caries');
    dropFx(t, 'fracture');
    dropFx(t, 'veneer');
    dropFx(t, 'sealant');
    removeRootCanal(t);
    dropFx(t, 'bridge');

    restoreTooth(t);

    t.fx.colorTo = t.baseColor.clone();
    t.fx.envTo = t.baseEnv;
    t.fx.extractT = 0;
    t.treatment = null;

    var bracket = state.braceBrackets[t.jaw].get(t.fdi);
    if (bracket) bracket.visible = true;

    if (t.shell) t.shell.scale.setScalar(1.035);
  }

  /* ---------------------------------------------------------------- *
   * Findings bridge (Digital Odontogram host page)
   *
   * The parent page posts the patient's recorded findings; each finding's
   * condition code maps onto a procedural overlay via FINDING_TREATMENT.
   * A tooth shows its highest-priority finding; BRACES findings switch the
   * whole jaw's orthodontic appliance on or off.
   * ---------------------------------------------------------------- */

  function setFindings(list) {
    state.pendingFindings = list || [];
    if (!state.ready) return;

    var byTooth = new Map();
    var babyGuides = new Map();
    var bracesJaws = { upper: false, lower: false };

    state.pendingFindings.forEach(function (f) {
      var n = Number(f.tooth);
      if (!n) return;
      if (n >= 51 && n <= 85 && f.code === 'BABY_TOOTH') {
        var g = guideFdi(n);
        if (!babyGuides.has(g)) babyGuides.set(g, []);
        babyGuides.get(g).push(f);
      }
      if (!byTooth.has(n)) byTooth.set(n, []);
      byTooth.get(n).push(f);
    });

    state.teeth.forEach(function (t) {
      var fs = (byTooth.get(t.fdi) || []).concat(babyGuides.get(t.fdi) || []);
      t.findings = fs;

      var best = null;
      var bestRank = TREATMENT_PRIORITY.length;
      fs.forEach(function (f) {
        var type = FINDING_TREATMENT[f.code];
        if (type === 'braces') {
          bracesJaws[t.jaw] = true;
          return;
        }
        if (!type) return;
        var rank = TREATMENT_PRIORITY.indexOf(type);
        if (rank >= 0 && rank < bestRank) {
          bestRank = rank;
          best = type;
        }
      });

      if ((t.treatment || null) !== best) setTreatment(t, best);

      if (t.labelEl) {
        var conds = fs.filter(function (f) { return f.category === 'condition'; });
        var mainCond = conds.filter(function (f) { return f.surface === 'whole'; })[0] || conds[0];
        t.labelEl.classList.toggle('has-finding', conds.length > 0);
        if (mainCond && mainCond.color) t.labelEl.style.setProperty('--finding', mainCond.color);
        else t.labelEl.style.removeProperty('--finding');
        t.labelEl.title = fs.length
          ? fs.map(function (f) {
              var kind = f.category === 'treatment' ? 'Treatment' : 'Condition';
              return kind + ': ' + f.label + (f.surface && f.surface !== 'whole' ? ' · ' + f.surface : '');
            }).join('\n')
          : '';
      }
    });

    ['upper', 'lower'].forEach(function (jaw) {
      var want = bracesJaws[jaw];
      if (want && !state.braceGroups[jaw]) {
        makeBraces(jaw);
        state.braces[jaw] = true;
      } else if (!want && state.braceGroups[jaw]) {
        removeBraces(jaw);
        state.braces[jaw] = false;
      }
    });

    // Force the tooltip to rebuild so the finding count is current.
    tooltip.dataset.key = '';
    updateTooltipContent();
  }

  /* ----- braces ----- */

  function makeBraces(jaw) {
    var node = jawNode(jaw);
    if (!node || state.braceGroups[jaw]) return;

    state.root.updateMatrixWorld(true);

    var group = new THREE.Group();
    group.name = 'Braces_' + jaw;
    node.add(group);

    var ws = worldScaleOf(node);
    var qJawInv = node.getWorldQuaternion(new THREE.Quaternion()).invert();

    // Tinted with the braces colour so the procedure reads at a glance.
    var bracketMat = new THREE.MeshStandardMaterial({
      color: 0x8fb4f5,
      emissive: 0x1d3f80,
      emissiveIntensity: 0.22,
      metalness: 0.78,
      roughness: 0.3,
      envMapIntensity: 0.9
    });
    var wireMat = new THREE.MeshStandardMaterial({
      color: 0x5f8ee8,
      emissive: 0x1d3f80,
      emissiveIntensity: 0.18,
      metalness: 0.88,
      roughness: 0.3,
      transparent: true,
      opacity: 0
    });

    var brackets = [];
    var byFdi = new Map();
    var points = [];

    var list = state.teeth.filter(function (t) {
      return t.jaw === jaw && braceAllowed(t);
    }).sort(function (a, b) { return archIndex(a) - archIndex(b); });

    list.forEach(function (t) {
      t.worldCenter.copy(t.centerLocal).applyMatrix4(t.mesh.matrixWorld);

      var dir = t.outward.clone().normalize();
      var hit = surfacePoint(t, dir);
      var pos = hit.clone().addScaledVector(dir, 0.014);

      var z = dir.clone().normalize();
      var x = new THREE.Vector3().crossVectors(Y_AXIS, z);
      if (x.lengthSq() < 1e-6) x.set(1, 0, 0);
      x.normalize();
      var y = new THREE.Vector3().crossVectors(z, x).normalize();

      var basis = new THREE.Matrix4().makeBasis(x, y, z);
      var qWorld = new THREE.Quaternion().setFromRotationMatrix(basis);
      var qLocal = qJawInv.clone().multiply(qWorld);

      var bracket = new THREE.Mesh(
        new THREE.BoxGeometry(0.064 / ws, 0.052 / ws, 0.022 / ws),
        bracketMat
      );

      bracket.position.copy(node.worldToLocal(pos.clone()));
      bracket.quaternion.copy(qLocal);
      bracket.scale.setScalar(0.01);
      bracket.raycast = function () {};
      group.add(bracket);

      brackets.push(bracket);
      byFdi.set(t.fdi, bracket);

      var front = pos.clone().addScaledVector(dir, 0.012);
      points.push(node.worldToLocal(front));
    });

    var curve = new THREE.CatmullRomCurve3(points, false, 'catmullrom', 0.4);
    var tube = new THREE.Mesh(
      new THREE.TubeGeometry(curve, 140, 0.011 / ws, 6, false),
      wireMat
    );
    tube.raycast = function () {};
    group.add(tube);

    group.userData = { t: 0, brackets: brackets, wire: wireMat, tube: tube, bracketMat: bracketMat };

    state.braceGroups[jaw] = group;
    state.braceBrackets[jaw] = byFdi;
  }

  function removeBraces(jaw) {
    var group = state.braceGroups[jaw];
    if (!group) return;

    if (group.parent) group.parent.remove(group);

    var u = group.userData;
    if (u) {
      if (u.tube) u.tube.geometry.dispose();
      if (u.bracketMat) u.bracketMat.dispose();
      if (u.wire) u.wire.dispose();
      u.brackets.forEach(function (b) { b.geometry.dispose(); });
    }

    state.braceGroups[jaw] = null;
    state.braceBrackets[jaw] = new Map();
  }

  function toggleBraces(jaw) {
    if (state.braceGroups[jaw]) {
      removeBraces(jaw);
      state.braces[jaw] = false;
    } else {
      makeBraces(jaw);
      state.braces[jaw] = true;
    }
    updateTooltipContent();
  }

  function updateTreatments(dt) {
    var lerpK = Math.min(1, dt * 7);
    state.treatTime += dt;

    for (var i = 0; i < state.teeth.length; i++) {
      var t = state.teeth[i];
      var fx = t.fx;

      if (fx.crown && fx.crownT < 1) {
        fx.crownT = Math.min(1, fx.crownT + dt / 0.6);
        var e = easeOutCubic(fx.crownT);
        fx.crown.position.copy(fx.crownRest)
          .addScaledVector(fx.crownSlide, 1 - e);
      }

      if (fx.filling && fx.fillT < 1) {
        fx.fillT = Math.min(1, fx.fillT + dt / 0.35);
        var fe = easeOutCubic(fx.fillT);
        fx.filling.scale.set(fe, fe, fe * 0.45);
      }

      if (fx.implant && fx.implantT < 1) {
        fx.implantT = Math.min(1, fx.implantT + dt / 0.65);
        var ie = easeOutCubic(fx.implantT);
        fx.implant.scale.y = 0.01 + 0.99 * ie;
      }

      if (fx.marker && fx.markerT < 1) {
        fx.markerT = Math.min(1, fx.markerT + dt / 0.45);
        var me = easeOutCubic(fx.markerT);
        var mats = fx.marker.userData;
        if (mats) {
          mats.discMat.opacity = me * mats.discOpacity;
          mats.ringMat.opacity = me * mats.ringOpacity;
        }
        fx.marker.scale.setScalar(0.3 + 0.7 * me);
      }

      if (fx.extractT > 0 && fx.extractT < 1) {
        fx.extractT = Math.min(1, fx.extractT + dt / 0.55);
        var xe = easeOutCubic(fx.extractT);
        t.mesh.material.opacity = 1 - xe;
        var shrink = 1 - 0.7 * xe;
        t.mesh.scale.set(
          t.transformOrig.scale.x * shrink,
          t.transformOrig.scale.y * shrink,
          t.transformOrig.scale.z * shrink
        );
        if (fx.extractT >= 1) t.mesh.visible = false;
      }

      if (fx.xform) {
        var x = fx.xform;
        x.t = Math.min(1, x.t + dt / x.dur);
        var xe2 = easeOutCubic(x.t);
        t.mesh.position.lerpVectors(x.p0, x.p1, xe2);
        t.mesh.quaternion.copy(x.q0).slerp(x.q1, xe2);
        if (x.t >= 1) fx.xform = null;
      }

      if (t.treatment === 'mobility' && fx.mob && !fx.xform) {
        var o = t.transformOrig;
        var ph = state.treatTime * 5.2 + fx.mob.phase;
        t.mesh.position.copy(o.position);
        t.mesh.quaternion.copy(o.quaternion);
        t.mesh.rotateOnAxis(fx.mob.axis, Math.sin(ph) * 0.085);
        t.mesh.position.addScaledVector(fx.mob.side, Math.sin(ph * 0.9 + 0.6) * 0.012);
      }

      if (fx.caries && fx.cariesT < 1) {
        fx.cariesT = Math.min(1, fx.cariesT + dt / 0.4);
        var ce = easeOutCubic(fx.cariesT);
        fx.caries.scale.setScalar(0.15 + 0.85 * ce);
      }

      if (fx.fracture && fx.fractureT < 1) {
        fx.fractureT = Math.min(1, fx.fractureT + dt / 0.45);
        var fre = easeOutCubic(fx.fractureT);
        fx.fracture.traverse(function (c) {
          if (c.material) c.material.opacity = fre;
        });
      }

      if (fx.veneer && fx.veneerT < 1) {
        fx.veneerT = Math.min(1, fx.veneerT + dt / 0.45);
        var ve = easeOutCubic(fx.veneerT);
        fx.veneer.material.opacity = ve * 0.94;
      }

      if (fx.sealant && fx.sealantT < 1) {
        fx.sealantT = Math.min(1, fx.sealantT + dt / 0.4);
        var se = easeOutCubic(fx.sealantT);
        fx.sealant.material.opacity = se * 0.95;
      }

      if (fx.rootcanal && fx.rcT < 1) {
        fx.rcT = Math.min(1, fx.rcT + dt / 0.5);
        var re = easeOutCubic(fx.rcT);
        var rm = fx.rcMats;
        if (rm) {
          if (rm.rootMat) rm.rootMat.opacity = re * 0.55;
          rm.canalMat.opacity = re;
          rm.accessMat.opacity = re;
        }
      }

      if (fx.bridge && fx.bridgeT < 1) {
        fx.bridgeT = Math.min(1, fx.bridgeT + dt / 0.5);
        var bre = easeOutCubic(fx.bridgeT);
        fx.bridgeMats.forEach(function (m) { m.opacity = bre; });
      }

      if (fx.colorTo) {
        t.mesh.material.color.lerp(fx.colorTo, lerpK);
        t.mesh.material.envMapIntensity +=
          (fx.envTo - t.mesh.material.envMapIntensity) * lerpK;
      }
    }

    ['upper', 'lower'].forEach(function (jaw) {
      var g = state.braceGroups[jaw];
      if (!g || !g.userData || g.userData.t >= 1) return;

      var u = g.userData;
      u.t = Math.min(1, u.t + dt / 0.6);
      var be = easeOutCubic(u.t);
      u.brackets.forEach(function (b) { b.scale.setScalar(0.01 + 0.99 * be); });
      u.wire.opacity = be;
    });
  }

  var raycaster = new THREE.Raycaster();
  var pointerNDC = new THREE.Vector2();

  function pick(clientX, clientY) {
    var rect = renderer.domElement.getBoundingClientRect();
    pointerNDC.x = ((clientX - rect.left) / rect.width) * 2 - 1;
    pointerNDC.y = -((clientY - rect.top) / rect.height) * 2 + 1;

    raycaster.setFromCamera(pointerNDC, camera);

    var meshes = [];
    for (var i = 0; i < state.teeth.length; i++) {
      var t = state.teeth[i];
      if (jawVisible(t) && t.mesh.visible) meshes.push(t.mesh);
    }

    var hits = raycaster.intersectObjects(meshes, false);
    return hits.length ? hits[0].object.userData.tooth : null;
  }

  var pointerDown = null;

  renderer.domElement.addEventListener('pointerdown', function (e) {
    pointerDown = { x: e.clientX, y: e.clientY };
    state.tween = null;
  });

  renderer.domElement.addEventListener('pointerup', function (e) {
    if (!pointerDown) return;
    var moved = Math.hypot(e.clientX - pointerDown.x, e.clientY - pointerDown.y);
    pointerDown = null;
    if (moved > 6) return;

    var tooth = pick(e.clientX, e.clientY);
    selectTooth(tooth || null);
  });

  renderer.domElement.addEventListener('pointermove', function (e) {
    if (e.pointerType === 'touch') return;
    if (e.buttons) { setHovered(null); return; }
    setHovered(pick(e.clientX, e.clientY));
  });

  renderer.domElement.addEventListener('pointerleave', function () {
    setHovered(null);
  });

  renderer.domElement.addEventListener('wheel', function () {
    state.tween = null;
  }, { passive: true });

  window.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') selectTooth(null);
    if (e.key === 'l' || e.key === 'L') toggleLabels();
  });

  /* ---------------------------------------------------------------- *
   * Controls
   * ---------------------------------------------------------------- */

  var jawSeg = document.getElementById('jaw-seg');

  function setJawMode(mode) {
    state.jawMode = mode;
    if (state.upper) state.upper.visible = mode !== 'lower';
    if (state.lower) state.lower.visible = mode !== 'upper';

    Array.prototype.forEach.call(jawSeg.children, function (btn) {
      var on = btn.dataset.jaw === mode;
      btn.classList.toggle('on', on);
      btn.setAttribute('aria-pressed', on ? 'true' : 'false');
    });

    if (state.selected && !jawVisible(state.selected)) selectTooth(null);
    if (state.hovered && !jawVisible(state.hovered)) setHovered(null);
    updateTooltipContent();
    focusVisibleJaw(mode);
  }

  function focusVisibleJaw(mode) {
    if (!state.ready || !state.home) return;

    if (mode === 'both') {
      resetView();
      return;
    }

    var jaw = mode === 'upper' ? state.upper : state.lower;
    if (!jaw) return;

    camera.updateMatrixWorld();
    var right = new THREE.Vector3().setFromMatrixColumn(camera.matrixWorld, 0);
    var camUp = new THREE.Vector3().setFromMatrixColumn(camera.matrixWorld, 1);
    var camDir = new THREE.Vector3().setFromMatrixColumn(camera.matrixWorld, 2);

    var tanV = Math.tan(THREE.MathUtils.degToRad(camera.fov) / 2);
    var tanH = tanV * camera.aspect;

    var target = new THREE.Box3().setFromObject(jaw).getCenter(new THREE.Vector3());
    var needed = measureFit(jaw, target, camDir, right, camUp, tanH, tanV);
    var dist = Math.max(needed * 1.2, 0.6);

    state.tween = {
      t: 0,
      duration: 0.6,
      fromPos: camera.position.clone(),
      toPos: target.clone().addScaledVector(camDir, dist),
      fromTarget: controls.target.clone(),
      toTarget: target
    };
  }

  jawSeg.addEventListener('click', function (e) {
    var btn = e.target.closest('button[data-jaw]');
    if (btn) setJawMode(btn.dataset.jaw);
  });

  var labelsBtn = document.getElementById('btn-labels');
  var gumsBtn = document.getElementById('btn-gums');

  function toggleLabels(force) {
    state.showLabels = typeof force === 'boolean' ? force : !state.showLabels;
    labelsBtn.classList.toggle('on', state.showLabels);
    labelsBtn.setAttribute('aria-pressed', state.showLabels ? 'true' : 'false');
  }

  function toggleGums(force) {
    state.showGums = typeof force === 'boolean' ? force : !state.showGums;
    state.gums.forEach(function (m) { m.visible = state.showGums; });
    if (state.tongue) state.tongue.visible = state.showGums;
    gumsBtn.classList.toggle('on', state.showGums);
    gumsBtn.setAttribute('aria-pressed', state.showGums ? 'true' : 'false');
  }

  labelsBtn.addEventListener('click', function () { toggleLabels(); });
  gumsBtn.addEventListener('click', function () { toggleGums(); });

  function resetView() {
    if (!state.home) return;
    state.tween = {
      t: 0,
      duration: 0.65,
      fromPos: camera.position.clone(),
      toPos: state.home.pos.clone(),
      fromTarget: controls.target.clone(),
      toTarget: state.home.target.clone()
    };
  }

  document.getElementById('btn-reset').addEventListener('click', resetView);

  openRange.addEventListener('input', function () {
    state.openTarget = Number(openRange.value) / 100;
    updateRangeFill();
  });

  function updateRangeFill() {
    var pct = Number(openRange.value);
    openRange.style.setProperty('--fill', pct + '%');
  }

  /* ---------------------------------------------------------------- *
   * Per-frame updates
   * ---------------------------------------------------------------- */

  var v3 = new THREE.Vector3();
  var v3b = new THREE.Vector3();
  var invMat = new THREE.Matrix4();

  function applyOpenAmount() {
    if (!state.lower) return;
    var openWorld = state.openValue * state.openMaxWorld;
    state.lower.position.copy(state.lowerBase).addScaledVector(state.lowerDownLocal, openWorld);

    // Keep the label ring centred on the open mouth.
    state.modelCenter.copy(state.baseCenter);
    state.modelCenter.y -= openWorld * 0.5;
  }

  function animateFocus(dt) {
    var ease = 1 - Math.pow(0.0001, dt);

    for (var i = 0; i < state.teeth.length; i++) {
      var t = state.teeth[i];
      var target = 0;
      if (t === state.selected) target = 1;
      else if (t === state.hovered) target = 0.52;

      if (!jawVisible(t)) target = 0;
      if (t.treatment === 'extraction') target = 0;

      t.glow += (target - t.glow) * Math.min(1, ease * 1.6);

      var glow = t.glow;

      if (glow < 0.002) glow = 0;

      t.mesh.material.emissiveIntensity = glow * 0.45;

      var shellOn = glow > 0.01;
      t.shell.visible = shellOn;
      if (shellOn) t.shell.material.uniforms.uIntensity.value = glow * 1.25;

      if (t.root) {
        // Missing / extracted teeth have no root; root-canal uses its own
        // translucent shell so the gutta-percha canals stay readable.
        var rootOn = !isToothHidden(t) && t.treatment !== 'rootcanal' && glow > 0.02;
        t.root.visible = rootOn;
        if (rootOn) {
          // Implant mode ghosts the root so the titanium screw reads clearly.
          var ghost = t.treatment === 'implant';
          t.root.material.opacity = ghost
            ? Math.min(0.42, glow * 0.46)
            : Math.min(1, glow * 1.1);
          t.root.material.depthWrite = !ghost;
        }
      }
    }
  }

  function updateGumFade() {
    var slots = [];
    if (state.selected && !isToothHidden(state.selected) && jawVisible(state.selected)) slots.push(state.selected);
    if (state.hovered && state.hovered !== state.selected && !isToothHidden(state.hovered) && jawVisible(state.hovered)) slots.push(state.hovered);

    for (var i = 0; i < 2; i++) {
      var t = slots[i];
      if (t && t.root && t.rootCenterLocal && t.glow > 0.02) {
        t.root.updateWorldMatrix(true, false);
        v3.copy(t.rootCenterLocal);
        t.root.localToWorld(v3);
        fadeUniforms.uFadeCenter.value[i].copy(v3);
        fadeUniforms.uFadeRadius.value[i] = t.rootRadiusWorld;
        fadeUniforms.uFadeAmount.value[i] = t.glow;
      } else {
        fadeUniforms.uFadeAmount.value[i] = 0;
      }
    }
  }

  // Lay out one jaw's FDI badges in tidy rows. Labels are sorted left-to-right
  // and evenly spaced above (upper) or below (lower) the arch, with leader
  // lines back to the tooth. On narrow screens they wrap into multiple rows.
  function layoutLabelRow(list, jaw, w, h) {
    if (!list.length) return;

    list.sort(function (a, b) { return a.screen.x - b.screen.x; });

    var minY = Infinity;
    var maxY = -Infinity;
    for (var i = 0; i < list.length; i++) {
      if (list[i].screen.y < minY) minY = list[i].screen.y;
      if (list[i].screen.y > maxY) maxY = list[i].screen.y;
    }

    var pad = 24;
    var topSafe = 78;          // keep clear of the floating top toolbar
    var bottomSafe = h - 64;   // keep clear of the Open slider
    var badge = 30;
    var gap = 5;
    var minSpacing = badge + gap;
    var available = Math.max(1, w - pad * 2);

    var perRow = Math.max(1, Math.floor(available / minSpacing) + 1);
    var rowCount = Math.ceil(list.length / perRow);
    var rowGap = badge + 6;
    var rowSize = Math.ceil(list.length / rowCount);

    for (var row = 0; row < rowCount; row++) {
      var chunk = list.slice(row * rowSize, (row + 1) * rowSize);
      if (!chunk.length) continue;

      var cMin = Infinity;
      var cMax = -Infinity;
      for (var j = 0; j < chunk.length; j++) {
        if (chunk[j].screen.x < cMin) cMin = chunk[j].screen.x;
        if (chunk[j].screen.x > cMax) cMax = chunk[j].screen.x;
      }

      var n = chunk.length;
      var maxSpacing = n > 1 ? available / (n - 1) : 0;
      var spacing = n > 1 ? Math.max(minSpacing, Math.min(52, maxSpacing, (cMax - cMin) / (n - 1))) : 0;
      var totalW = spacing * (n - 1);
      var startX = (cMin + cMax) / 2 - totalW / 2;
      startX = clamp(startX, pad, w - pad - totalW);

      var baseY;
      if (jaw === 'upper') {
        baseY = Math.max(topSafe + (rowCount - 1) * rowGap, minY - 38);
      } else {
        baseY = Math.min(bottomSafe - (rowCount - 1) * rowGap, maxY + 38);
      }

      var y = jaw === 'upper' ? baseY - row * rowGap : baseY + row * rowGap;

      for (var k = 0; k < n; k++) {
        chunk[k].screen.bx = startX + k * spacing;
        chunk[k].screen.by = y;
      }
    }
  }

  function updateLabels(w, h) {
    // The lower jaw moves with the opening slider, so refresh world matrices
    // before projecting the tooth centres.
    if (state.root) state.root.updateMatrixWorld(true);

    var active = [];
    var upperList = [];
    var lowerList = [];

    for (var i = 0; i < state.teeth.length; i++) {
      var t = state.teeth[i];
      var el = t.labelEl;

      // Colour-code the badge ring with the tooth's active treatment (preferring
      // recorded treatments when both conditions and treatments exist).
      var treatTag = activeTreatment(t);
      var ringColor = '';
      if (t.findings && t.findings.length) {
        var recTreat = t.findings.filter(function (f) { return f.category === 'treatment'; })[0];
        if (recTreat) {
          var mapped = FINDING_TREATMENT[recTreat.code];
          ringColor = (mapped && TREATMENTS[mapped] && TREATMENTS[mapped].color) || recTreat.color || '';
        }
      }
      if (!ringColor && treatTag && TREATMENTS[treatTag]) {
        ringColor = TREATMENTS[treatTag].color;
      }
      if (t._labelTreat !== ringColor) {
        t._labelTreat = ringColor;
        if (ringColor) {
          el.classList.add('treated');
          el.style.setProperty('--treat', ringColor);
        } else {
          el.classList.remove('treated');
          el.style.removeProperty('--treat');
        }
      }

      var visibleJaw = jawVisible(t);

      // Live world centre (follows the jaw opening).
      t.worldCenter.copy(t.centerLocal).applyMatrix4(t.mesh.matrixWorld);
      v3.copy(t.worldCenter).project(camera);

      var sx = (v3.x * 0.5 + 0.5) * w;
      var sy = (-v3.y * 0.5 + 0.5) * h;
      var onScreen = v3.z < 1 && v3.z > -1 && sx > -120 && sx < w + 120 && sy > -120 && sy < h + 120;

      var facing = 0;
      if (visibleJaw && onScreen) {
        v3b.copy(camera.position).sub(t.worldCenter).normalize();
        facing = t.outward.dot(v3b);
      }

      var alpha = visibleJaw && onScreen ? smoothstep(-0.78, -0.72, facing) : 0;

      t.screen.x = sx;
      t.screen.y = sy;
      t.screen.z = v3.z;
      t.screen.alpha = alpha;

      if (alpha <= 0.01) {
        t.screen.on = false;
        el.style.visibility = 'hidden';
        el.style.opacity = '0';
        t.leaderGroup.style.display = 'none';
        continue;
      }

      t.screen.on = true;
      el.style.visibility = 'visible';
      el.style.opacity = alpha.toFixed(3);

      active.push(t);
      if (t.jaw === 'upper') upperList.push(t);
      else lowerList.push(t);
    }

    // Organise the badges into clean rows instead of letting them crowd the
    // teeth: upper labels above the arch, lower labels below it.
    layoutLabelRow(upperList, 'upper', w, h);
    layoutLabelRow(lowerList, 'lower', w, h);

    for (var k = 0; k < active.length; k++) {
      var tooth = active[k];
      var s = tooth.screen;

      s.bx = clamp(s.bx, 22, w - 22);
      s.by = clamp(s.by, 22, h - 22);

      tooth.labelEl.style.transform =
        'translate3d(' + s.bx.toFixed(1) + 'px,' + s.by.toFixed(1) + 'px,0) translate(-50%,-50%)';
      tooth.labelEl.style.zIndex = String(Math.round(1000 - s.z * 500));

      if (!state.showLabels) {
        tooth.labelEl.style.visibility = 'hidden';
        tooth.leaderGroup.style.display = 'none';
        continue;
      }

      var ang = Math.atan2(s.y - s.by, s.x - s.bx);
      var badgeR = 15;

      tooth.lineEl.setAttribute('x1', (s.bx + Math.cos(ang) * badgeR).toFixed(1));
      tooth.lineEl.setAttribute('y1', (s.by + Math.sin(ang) * badgeR).toFixed(1));
      tooth.lineEl.setAttribute('x2', s.x.toFixed(1));
      tooth.lineEl.setAttribute('y2', s.y.toFixed(1));
      tooth.lineEl.style.opacity = (s.alpha * 0.85).toFixed(3);

      tooth.dotEl.setAttribute('cx', s.x.toFixed(1));
      tooth.dotEl.setAttribute('cy', s.y.toFixed(1));
      tooth.dotEl.style.opacity = (s.alpha * 0.85).toFixed(3);

      tooth.leaderGroup.style.display = '';
    }
  }

  function updateTooltip(w, h) {
    var t = state.hovered || state.selected;

    if (!t || !jawVisible(t) || !t.screen.on) {
      tooltip.classList.remove('show');
      return;
    }

    updateTooltipContent();

    var tw = tooltip.offsetWidth;
    var th = tooltip.offsetHeight;
    var pad = 10;

    var left = t.screen.x;
    var top = t.screen.y - 96;
    var below = false;

    if (top - th < pad) {
      top = t.screen.y + 60;
      below = true;
    }

    left = clamp(left, pad + tw / 2, w - pad - tw / 2);
    if (below) {
      top = Math.min(top, h - pad - th);
    } else {
      top = Math.max(top, pad + th);
    }

    tooltip.style.left = left.toFixed(1) + 'px';
    tooltip.style.top = top.toFixed(1) + 'px';
    tooltip.style.setProperty('--ty', below ? '0%' : '-100%');
    tooltip.classList.add('show');
  }

  /* ---------------------------------------------------------------- *
   * Math helpers
   * ---------------------------------------------------------------- */

  function measureFit(object, target, camDir, right, camUp, tanH, tanV) {
    var needed = 0;
    var sample = new THREE.Vector3();

    object.updateMatrixWorld(true);
    object.traverse(function (o) {
      if (!o.isMesh || !o.geometry || !o.geometry.attributes.position) return;
      if (!o.visible) return;

      var attr = o.geometry.attributes.position;
      var step = Math.max(1, Math.floor(attr.count / 500));

      for (var i = 0; i < attr.count; i += step) {
        sample.fromBufferAttribute(attr, i).applyMatrix4(o.matrixWorld).sub(target);
        var pz = sample.dot(camDir);
        needed = Math.max(
          needed,
          pz + Math.abs(sample.dot(right)) / tanH,
          pz + Math.abs(sample.dot(camUp)) / tanV
        );
      }
    });

    return needed;
  }

  function clamp(v, min, max) {
    return v < min ? min : v > max ? max : v;
  }

  function smoothstep(edge0, edge1, x) {
    var t = clamp((x - edge0) / (edge1 - edge0), 0, 1);
    return t * t * (3 - 2 * t);
  }

  function easeOutCubic(t) {
    var p = 1 - t;
    return 1 - p * p * p;
  }

  /* ---------------------------------------------------------------- *
   * Resize + render loop
   * ---------------------------------------------------------------- */

  function resize() {
    var w = stage.clientWidth || window.innerWidth;
    var h = stage.clientHeight || window.innerHeight;
    renderer.setSize(w, h, false);
    camera.aspect = w / Math.max(1, h);
    camera.updateProjectionMatrix();
    state.labelOffset = Math.max(32, Math.min(48, Math.min(w, h) * 0.045));
  }

  if (window.ResizeObserver) {
    new ResizeObserver(resize).observe(stage);
  } else {
    window.addEventListener('resize', resize);
  }

  function tick(now) {
    requestAnimationFrame(tick);

    var dt = state.lastTime ? Math.min((now - state.lastTime) / 1000, 0.05) : 0.016;
    state.lastTime = now;

    if (state.tween) {
      var tw = state.tween;
      tw.t = Math.min(1, tw.t + dt / tw.duration);
      var e = easeOutCubic(tw.t);
      camera.position.lerpVectors(tw.fromPos, tw.toPos, e);
      controls.target.lerpVectors(tw.fromTarget, tw.toTarget, e);
      if (tw.t >= 1) state.tween = null;
    }

    // Ease the jaw open/closed.
    if (Math.abs(state.openTarget - state.openValue) > 0.0005) {
      state.openValue += (state.openTarget - state.openValue) * Math.min(1, dt * 9);
      applyOpenAmount();
    }

    controls.update();

    var w = stage.clientWidth;
    var h = stage.clientHeight;

    animateFocus(dt);
    updateGumFade();
    updateTreatments(dt);
    updateLabels(w, h);
    updateTooltip(w, h);

    renderer.render(scene, camera);
  }

  /* ---------------------------------------------------------------- *
   * Boot
   * ---------------------------------------------------------------- */

  resize();
  updateRangeFill();
  startLoading();

  // Bridge for the host application (the Digital Odontogram page).
  if (window.parent && window.parent !== window) {
    window.addEventListener('message', function (e) {
      var d = e.data;
      if (!d || typeof d !== 'object') return;
      if (d.type === 'odonto:findings') setFindings(d.findings);
      else if (d.type === 'odonto:select') selectFdi(d.fdi);
      else if (d.type === 'odonto:clear') setSelectedTooth(null);
    });
  }

  // Small debug/automation surface (used by the standalone build's tests).
  window.__dentalViewer = {
    state: state,
    renderer: renderer,
    scene: scene,
    camera: camera,
    controls: controls,
    fadeUniforms: fadeUniforms,
    select: function (fdi) { selectTooth(state.byFdi.get(fdi) || null); },
    selectFdi: selectFdi,
    clearSelection: function () { setSelectedTooth(null); },
    setFindings: setFindings,
    onSelect: function (cb) { state.onSelect = cb; },
    setJaw: setJawMode,
    setLabels: toggleLabels,
    setGums: toggleGums,
    resetView: resetView
  };
})();

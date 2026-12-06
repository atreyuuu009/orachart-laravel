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
    lastTime: 0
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
      mesh.material.userData.baseColor = new THREE.Color(0xf7f0e4);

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
        rootMesh.material.userData.baseColor = new THREE.Color(0xc2a46b);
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
        glow: 0,
        findings: [],
        missing: false,
        conditionColor: null,
        baseColor: new THREE.Color(0xf7f0e4),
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

  function applyToothPaint(t) {
    var mat = t.mesh && t.mesh.material;
    if (!mat) return;

    mat.color.copy(t.baseColor);
    mat.transparent = false;
    mat.opacity = 1;
    mat.depthWrite = true;

    if (t.missing) {
      mat.color.setHex(0x9aa3b2);
      mat.transparent = true;
      mat.opacity = 0.26;
      mat.depthWrite = false;
    } else if (t.conditionColor) {
      mat.color.lerp(t.conditionColor, 0.62);
    }
    mat.needsUpdate = true;

    if (t.root && t.root.material) {
      var rm = t.root.material;
      rm.color.copy(rm.userData.baseColor || new THREE.Color(0xc2a46b));
      if (t.missing) rm.color.setHex(0x9aa3b2);
      else if (t.conditionColor) rm.color.lerp(t.conditionColor, 0.3);
      rm.needsUpdate = true;
    }
  }

  function setFindings(list) {
    state.pendingFindings = list || [];
    if (!state.ready) return;

    var grouped = new Map();
    state.pendingFindings.forEach(function (f) {
      var n = Number(f.tooth);
      if (!n) return;
      if (!grouped.has(n)) grouped.set(n, []);
      grouped.get(n).push(f);
    });

    state.teeth.forEach(function (t) {
      var fs = grouped.get(t.fdi) || [];
      var missing = false;
      var main = null;

      for (var i = 0; i < fs.length; i++) {
        if (fs[i].code === 'MISSING' || fs[i].code === 'EXTRACTED') missing = true;
        if (!main && fs[i].surface === 'whole') main = fs[i];
      }
      if (!main) main = fs[0] || null;

      t.findings = fs;
      t.missing = missing;
      t.conditionColor = main && main.color ? new THREE.Color(main.color) : null;

      applyToothPaint(t);

      if (t.labelEl) {
        t.labelEl.classList.toggle('has-finding', fs.length > 0);
        t.labelEl.classList.toggle('is-missing', missing);
        if (main && main.color) t.labelEl.style.setProperty('--finding', main.color);
        else t.labelEl.style.removeProperty('--finding');
        t.labelEl.title = fs.length
          ? fs.map(function (f) {
              return f.label + (f.surface && f.surface !== 'whole' ? ' · ' + f.surface : '');
            }).join('\n')
          : '';
      }
    });

    // Force the tooltip to rebuild so the finding count is current.
    tooltip.dataset.fdi = '';
    updateTooltipContent();
  }

  function updateTooltipContent() {
    var t = state.hovered || state.selected;

    if (!t || !jawVisible(t)) {
      tooltip.classList.remove('show');
      return;
    }

    var findingCount = (t.findings && t.findings.length) || 0;

    if (tooltip.dataset.fdi !== String(t.fdi) || tooltip.dataset.count !== String(findingCount)) {
      tooltip.dataset.fdi = String(t.fdi);
      tooltip.dataset.count = String(findingCount);
      tooltip.innerHTML =
        '<span class="tt-num">' + t.fdi + '</span>' +
        '<span class="tt-sep">·</span>' +
        '<span class="tt-name">' + t.info.name + '</span>' +
        '<span class="tt-chip">' + t.info.quadrantShort + '</span>' +
        (findingCount
          ? '<span class="tt-count" title="Recorded findings">' + findingCount + '</span>'
          : '');
    }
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
      if (jawVisible(t)) meshes.push(t.mesh);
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

      t.glow += (target - t.glow) * Math.min(1, ease * 1.6);

      var glow = t.glow;

      if (glow < 0.002) glow = 0;

      t.mesh.material.emissiveIntensity = glow * 0.45;

      var shellOn = glow > 0.01;
      t.shell.visible = shellOn;
      if (shellOn) t.shell.material.uniforms.uIntensity.value = glow * 1.25;

      if (t.root) {
        var rootOn = glow > 0.02 && !t.missing;
        t.root.visible = rootOn;
        if (rootOn) t.root.material.opacity = Math.min(1, glow * 1.1);
      }
    }
  }

  function updateGumFade() {
    var slots = [];
    if (state.selected && jawVisible(state.selected)) slots.push(state.selected);
    if (state.hovered && state.hovered !== state.selected && jawVisible(state.hovered)) slots.push(state.hovered);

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
